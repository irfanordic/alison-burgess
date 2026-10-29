<?php

namespace Tests;

use App\Enums\Role;
use App\Models\Firm;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** A user who belongs to $firm (or a new firm) with $role, working in that firm. */
    protected function member(Role $role, ?Firm $firm = null): User
    {
        $firm ??= Firm::factory()->create();
        $user = User::factory()->create(['current_firm_id' => $firm->id]);
        $firm->memberships()->create(['user_id' => $user->id, 'role' => $role]);

        return $user;
    }

    /**
     * A pending invitation and its raw link token.
     *
     * @return array{0: Invitation, 1: string}
     */
    protected function invitation(User $inviter, string $email = 'new.person@example.test', Role $role = Role::Paralegal): array
    {
        $token = Invitation::newToken();

        $invitation = Invitation::withoutGlobalScopes()->create([
            'firm_id' => $inviter->current_firm_id,
            'invited_by' => $inviter->id,
            'email' => $email,
            'role' => $role,
            'token_hash' => Invitation::hashToken($token),
            'expires_at' => now()->addDays(Invitation::LIFETIME_DAYS),
        ]);

        return [$invitation, $token];
    }
}
