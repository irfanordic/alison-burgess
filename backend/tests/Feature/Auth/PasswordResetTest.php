<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Http\Responses\PasswordResetLinkRequested;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_known_and_unknown_addresses_get_exactly_the_same_answer(): void
    {
        Notification::fake();
        $user = $this->member(Role::Lawyer);

        $known = $this->postJson('/auth/forgot-password', ['email' => $user->email]);
        $unknown = $this->postJson('/auth/forgot-password', ['email' => 'nobody@example.test']);

        $known->assertOk()->assertExactJson(['message' => PasswordResetLinkRequested::MESSAGE]);
        $unknown->assertOk()->assertExactJson(['message' => PasswordResetLinkRequested::MESSAGE]);
        Notification::assertSentTo($user, ResetPassword::class);
        Notification::assertSentTimes(ResetPassword::class, 1);
    }

    public function test_the_emailed_link_opens_the_frontends_reset_page(): void
    {
        Notification::fake();
        $user = $this->member(Role::Lawyer);

        $this->postJson('/auth/forgot-password', ['email' => $user->email])->assertOk();

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $url = $notification->toMail($user)->actionUrl;

            return str_starts_with($url, 'http://localhost:3000/reset-password?token=')
                && str_contains($url, 'email='.urlencode($user->email));
        });
    }

    public function test_the_link_sets_a_new_password_and_is_audited(): void
    {
        Notification::fake();
        $user = $this->member(Role::Lawyer);
        $this->postJson('/auth/forgot-password', ['email' => $user->email]);
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        $this->postJson('/auth/reset-password', [
            'token' => $token, 'email' => $user->email,
            'password' => 'a-brand-new-long-password', 'password_confirmation' => 'a-brand-new-long-password',
        ])->assertOk();

        $this->assertTrue(Hash::check('a-brand-new-long-password', $user->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password_reset', 'user_id' => $user->id]);

        // The link works once.
        $this->postJson('/auth/reset-password', [
            'token' => $token, 'email' => $user->email,
            'password' => 'yet-another-long-password', 'password_confirmation' => 'yet-another-long-password',
        ])->assertUnprocessable();
    }
}
