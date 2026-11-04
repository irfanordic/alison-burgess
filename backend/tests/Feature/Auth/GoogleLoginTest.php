<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleLoginTest extends TestCase
{
    use RefreshDatabase;

    private const LOGIN = 'http://localhost:3000/login';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'services.google.client_id' => 'client-id',
            'services.google.client_secret' => 'client-secret',
        ]);
    }

    /** Clicks "Sign in with Google" and returns the state Google would hand back. */
    private function startSigningIn(string $next = ''): string
    {
        $url = $this->get('/auth/google/redirect'.($next ? '?next='.urlencode($next) : ''))->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query['state'];
    }

    private function fakeGoogle(string $email, string $googleId = 'google-123', bool $verified = true): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-123', 'expires_in' => 3599, 'token_type' => 'Bearer']),
            'openidconnect.googleapis.com/v1/userinfo' => Http::response(['sub' => $googleId, 'email' => $email, 'email_verified' => $verified]),
        ]);
    }

    public function test_the_login_page_learns_whether_google_sign_in_is_set_up(): void
    {
        $this->getJson('/api/auth/options')->assertOk()->assertExactJson(['google' => true]);

        config(['services.google.client_id' => null]);
        $this->getJson('/api/auth/options')->assertOk()->assertExactJson(['google' => false]);
    }

    public function test_the_button_sends_the_visitor_to_google_asking_only_who_they_are(): void
    {
        $url = $this->get('/auth/google/redirect')->headers->get('Location');

        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('openid email', $query['scope']);
        $this->assertSame('http://localhost:3000/backend/auth/google/callback', $query['redirect_uri']);
        $this->assertSame(40, strlen($query['state']));
    }

    public function test_a_member_signs_in_with_the_google_account_matching_their_email(): void
    {
        $user = $this->member(Role::Lawyer);
        $this->fakeGoogle(strtoupper($user->email));
        $state = $this->startSigningIn('/matters/7');

        $this->get("/auth/google/callback?state={$state}&code=one-time-code")
            ->assertRedirect('http://localhost:3000/matters/7');

        $this->assertAuthenticatedAs($user);
        $this->assertSame('google-123', $user->fresh()->google_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.google_linked', 'user_id' => $user->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'user_id' => $user->id]);
    }

    public function test_once_linked_the_google_account_still_works_after_its_address_changes(): void
    {
        $user = $this->member(Role::Lawyer);
        $user->forceFill(['google_id' => 'google-123'])->save();
        $this->fakeGoogle('new-address@gmail.test');

        $this->get('/auth/google/callback?state='.$this->startSigningIn().'&code=c')
            ->assertRedirect('http://localhost:3000/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_nobody_is_signed_up_by_google_alone(): void
    {
        $this->fakeGoogle('stranger@gmail.test');

        $this->get('/auth/google/callback?state='.$this->startSigningIn().'&code=c')
            ->assertRedirect(self::LOGIN.'?google=no-account');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'stranger@gmail.test']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login_failed', 'user_id' => null]);
    }

    public function test_an_unverified_google_address_is_not_trusted(): void
    {
        $user = $this->member(Role::Lawyer);
        $this->fakeGoogle($user->email, verified: false);

        $this->get('/auth/google/callback?state='.$this->startSigningIn().'&code=c')
            ->assertRedirect(self::LOGIN.'?google=unverified');

        $this->assertGuest();
    }

    public function test_a_member_linked_to_one_google_account_cannot_be_reached_through_another(): void
    {
        $user = $this->member(Role::Lawyer);
        $user->forceFill(['google_id' => 'google-original'])->save();
        $this->fakeGoogle($user->email, googleId: 'google-other');

        $this->get('/auth/google/callback?state='.$this->startSigningIn().'&code=c')
            ->assertRedirect(self::LOGIN.'?google=no-account');

        $this->assertGuest();
    }

    public function test_a_callback_without_our_state_is_refused(): void
    {
        $this->member(Role::Lawyer);

        // A callback started in someone else's browser (login CSRF), or replayed.
        $this->get('/auth/google/callback?state=forged&code=c')->assertRedirect(self::LOGIN.'?google=expired');
        $state = $this->startSigningIn();
        $this->get("/auth/google/callback?state={$state}&error=access_denied")->assertRedirect(self::LOGIN.'?google=denied');
        $this->get("/auth/google/callback?state={$state}&code=c")->assertRedirect(self::LOGIN.'?google=expired');

        $this->assertGuest();
        Http::assertNothingSent();
    }

    public function test_two_factor_still_asks_for_the_code_after_google(): void
    {
        $user = $this->member(Role::Lawyer);
        $user->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();
        $this->fakeGoogle($user->email);

        $this->get('/auth/google/callback?state='.$this->startSigningIn('/time').'&code=c')
            ->assertRedirect(self::LOGIN.'?google=two-factor&next=%2Ftime')
            ->assertSessionHas('login.id', $user->id);

        $this->assertGuest();
    }

    public function test_only_paths_inside_the_app_are_used_after_signing_in(): void
    {
        $user = $this->member(Role::Lawyer);
        $this->fakeGoogle($user->email);

        $this->get('/auth/google/callback?state='.$this->startSigningIn('//evil.example').'&code=c')
            ->assertRedirect('http://localhost:3000/dashboard');
    }

    public function test_the_button_explains_when_google_is_not_set_up(): void
    {
        config(['services.google.client_id' => null]);

        $this->get('/auth/google/redirect')->assertRedirect(self::LOGIN.'?google=unavailable');
    }
}
