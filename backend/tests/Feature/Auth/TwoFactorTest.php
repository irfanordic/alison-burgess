<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    /** The code that confirmed 2FA in enableTwoFactor(), kept so a test can try to replay it. */
    private string $confirmationCode;

    /**
     * The 6-digit code an authenticator app shows now, or $step 30-second windows later.
     * Fortify refuses to accept the same code twice (replay protection).
     */
    private function code(User $user, int $step = 0): string
    {
        $google2fa = new Google2FA;

        return $google2fa->oathTotp(decrypt($user->fresh()->two_factor_secret), $google2fa->getTimestamp() + $step);
    }

    private function enableTwoFactor(User $user): void
    {
        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/auth/user/two-factor-authentication')
            ->assertOk();

        $this->confirmationCode = $this->code($user);

        $this->postJson('/auth/user/confirmed-two-factor-authentication', ['code' => $this->confirmationCode])
            ->assertOk();
    }

    public function test_a_user_can_enable_two_factor_with_a_code_from_their_app(): void
    {
        $user = $this->member(Role::Owner);

        $this->enableTwoFactor($user);

        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.two_factor_enabled', 'user_id' => $user->id]);
    }

    public function test_enabling_two_factor_requires_a_recent_password_confirmation(): void
    {
        $user = $this->member(Role::Owner);

        $this->actingAs($user)
            ->postJson('/auth/user/two-factor-authentication')
            ->assertStatus(423);

        $this->assertNull($user->fresh()->two_factor_secret);
    }

    private function loggedOutUserWithTwoFactor(): User
    {
        $user = $this->member(Role::Owner);
        $this->enableTwoFactor($user);
        $this->postJson('/auth/logout');
        $this->flushSession();
        auth()->forgetGuards();

        return $user;
    }

    public function test_login_with_two_factor_requires_the_code_before_the_user_is_logged_in(): void
    {
        $user = $this->loggedOutUserWithTwoFactor();

        $this->postJson('/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJson(['two_factor' => true]);
        $this->assertGuest();

        $this->postJson('/auth/two-factor-challenge', ['code' => '000000'])->assertUnprocessable();
        $this->assertGuest();

        $this->postJson('/auth/two-factor-challenge', ['code' => $this->code($user, step: 1)])->assertNoContent();
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_code_used_to_enable_two_factor_cannot_be_replayed_to_log_in(): void
    {
        $user = $this->loggedOutUserWithTwoFactor();
        $this->postJson('/auth/login', ['email' => $user->email, 'password' => 'password']);

        // Replay the exact code, not a freshly generated one: if the 30-second window rolled over
        // since enabling, a fresh code would be a new, unused code and rightly succeed.
        $this->postJson('/auth/two-factor-challenge', ['code' => $this->confirmationCode])->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_a_recovery_code_works_once(): void
    {
        $user = $this->loggedOutUserWithTwoFactor();
        $recoveryCode = $user->fresh()->recoveryCodes()[0];

        $this->postJson('/auth/login', ['email' => $user->email, 'password' => 'password']);
        $this->postJson('/auth/two-factor-challenge', ['recovery_code' => $recoveryCode])->assertNoContent();
        $this->assertAuthenticatedAs($user);
        $this->assertNotContains($recoveryCode, $user->fresh()->recoveryCodes());
    }

    public function test_turning_two_factor_off_requires_password_confirmation_and_is_audited(): void
    {
        $user = $this->member(Role::Owner);
        $this->enableTwoFactor($user);
        $this->flushSession();

        $this->actingAs($user)->deleteJson('/auth/user/two-factor-authentication')->assertStatus(423);
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());

        $this->withSession(['auth.password_confirmed_at' => time()])
            ->deleteJson('/auth/user/two-factor-authentication')
            ->assertOk();

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.two_factor_disabled', 'user_id' => $user->id]);
    }
}
