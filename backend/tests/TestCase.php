<?php

namespace Tests;

use App\Enums\Role;
use App\Models\Firm;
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
}
