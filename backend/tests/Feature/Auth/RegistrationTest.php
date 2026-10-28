<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Firm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function signUp(array $overrides = [])
    {
        return $this->postJson('/auth/register', array_merge([
            'firm_name' => 'Rivera Law',
            'name' => 'Dana Rivera',
            'email' => 'dana@example.test',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
        ], $overrides));
    }

    public function test_sign_up_creates_the_user_their_firm_and_an_owner_membership(): void
    {
        $this->signUp()->assertCreated();

        $user = User::where('email', 'dana@example.test')->firstOrFail();
        $firm = Firm::where('name', 'Rivera Law')->firstOrFail();

        $this->assertAuthenticatedAs($user);
        $this->assertSame($firm->id, $user->current_firm_id);
        $this->assertSame(Role::Owner, $user->currentRole());
        $this->assertSame(
            ['firm.created', 'user.registered', 'auth.login'],
            AuditLog::withoutGlobalScopes()->orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_sign_up_requires_a_firm_name_and_a_long_password(): void
    {
        $this->signUp(['firm_name' => '', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['firm_name', 'password']);

        $this->assertDatabaseCount('firms', 0);
        $this->assertGuest();
    }

    public function test_an_email_can_only_be_registered_once(): void
    {
        $this->signUp()->assertCreated();
        $this->postJson('/auth/logout')->assertNoContent();

        $this->signUp(['firm_name' => 'Other Firm'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('firms', 1);
    }
}
