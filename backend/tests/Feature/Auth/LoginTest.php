<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_member_can_log_in_and_out(): void
    {
        $user = $this->member(Role::Lawyer);

        $this->postJson('/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJson(['two_factor' => false]);
        $this->assertAuthenticatedAs($user);

        $this->postJson('/auth/logout')->assertNoContent();
        $this->assertGuest();

        $this->assertSame(
            ['auth.login', 'auth.logout'],
            AuditLog::withoutGlobalScopes()->orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_a_wrong_password_is_rejected_and_audited_without_storing_the_password(): void
    {
        $user = $this->member(Role::Lawyer);

        $this->postJson('/auth/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
        $this->assertGuest();

        $log = AuditLog::withoutGlobalScopes()->sole();
        $this->assertSame('auth.login_failed', $log->action);
        $this->assertSame($user->current_firm_id, $log->firm_id);
        $this->assertSame(['email' => $user->email], $log->metadata);
        $this->assertStringNotContainsString('wrong-password', json_encode($log->getAttributes()));
    }

    public function test_login_is_rate_limited_after_five_attempts(): void
    {
        $user = $this->member(Role::Lawyer);

        foreach (range(1, 5) as $attempt) {
            $this->postJson('/auth/login', ['email' => $user->email, 'password' => 'nope'])->assertUnprocessable();
        }

        $this->postJson('/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertTooManyRequests();
        $this->assertGuest();
    }

    public function test_logging_in_again_while_logged_in_returns_json_not_a_redirect(): void
    {
        $user = $this->member(Role::Lawyer);

        $this->actingAs($user)
            ->postJson('/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertConflict()
            ->assertJsonPath('message', 'You are already logged in.');
    }
}
