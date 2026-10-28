<?php

namespace Tests\Feature;

use App\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_get_401(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_it_returns_the_user_firm_role_and_abilities(): void
    {
        $owner = $this->member(Role::Owner);

        $this->actingAs($owner)->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.email', $owner->email)
            ->assertJsonPath('user.two_factor_enabled', false)
            ->assertJsonPath('firm.id', $owner->current_firm_id)
            ->assertJsonPath('role', 'owner')
            ->assertJsonPath('abilities', Role::Owner->abilities())
            ->assertJsonMissingPath('user.password');
    }

    public function test_a_paralegal_has_no_privileged_abilities(): void
    {
        $paralegal = $this->member(Role::Paralegal);

        $this->actingAs($paralegal)->getJson('/api/me')
            ->assertJsonPath('role', 'paralegal')
            ->assertJsonPath('abilities', []);
    }
}
