<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AcceptInvitationTest extends TestCase
{
    use RefreshDatabase;

    /** Requests from the Next.js app carry its Referer, which turns on Laravel sessions (Sanctum). */
    private function fromFrontend(): static
    {
        return $this->withHeader('Referer', config('app.frontend_url'));
    }

    private function newAccount(): array
    {
        return ['name' => 'Riley Park', 'password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1'];
    }

    public function test_a_new_person_can_see_and_accept_an_invitation(): void
    {
        $owner = $this->member(Role::Owner);
        [$invitation, $token] = $this->invitation($owner, 'riley@example.test', Role::Lawyer);

        $this->getJson("/api/invitations/{$token}")
            ->assertOk()
            ->assertJsonPath('firm.name', $owner->currentFirm->name)
            ->assertJsonPath('email', 'riley@example.test')
            ->assertJsonPath('role', 'lawyer')
            ->assertJsonPath('invited_by', $owner->name)
            ->assertJsonPath('account_exists', false);

        $this->fromFrontend()->postJson("/api/invitations/{$token}/accept", $this->newAccount())
            ->assertOk()
            ->assertJsonPath('firm.id', $owner->current_firm_id);

        $riley = User::where('email', 'riley@example.test')->sole();
        $this->assertAuthenticatedAs($riley);
        $this->assertSame($owner->current_firm_id, $riley->current_firm_id);
        $this->assertSame(Role::Lawyer, $riley->load('memberships')->currentRole());
        $this->assertNotNull($invitation->fresh()->accepted_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'invitation.accepted', 'user_id' => $riley->id, 'firm_id' => $owner->current_firm_id]);
    }

    public function test_a_link_works_only_once(): void
    {
        [, $token] = $this->invitation($this->member(Role::Owner));

        $this->fromFrontend()->postJson("/api/invitations/{$token}/accept", $this->newAccount())->assertOk();
        auth()->guard('web')->logout();

        $this->getJson("/api/invitations/{$token}")->assertNotFound();
        $this->fromFrontend()->postJson("/api/invitations/{$token}/accept", $this->newAccount())->assertNotFound();
    }

    public function test_expired_revoked_and_unknown_links_are_rejected_the_same_way(): void
    {
        $owner = $this->member(Role::Owner);
        [, $expired] = $this->invitation($owner, 'a@example.test');
        [$revokedInvitation, $revoked] = $this->invitation($owner, 'b@example.test');
        $revokedInvitation->forceFill(['revoked_at' => now()])->save();
        $this->travel(8)->days();

        foreach ([$expired, $revoked, str_repeat('x', 48)] as $token) {
            $this->getJson("/api/invitations/{$token}")
                ->assertNotFound()
                ->assertJsonPath('message', 'This invitation link is invalid or has expired.');
        }

        $this->assertDatabaseCount('users', 1);
    }

    public function test_someone_with_an_account_must_log_in_before_accepting(): void
    {
        $owner = $this->member(Role::Owner);
        $existing = $this->member(Role::Owner);
        [, $token] = $this->invitation($owner, $existing->email);

        $this->getJson("/api/invitations/{$token}")->assertJsonPath('account_exists', true);

        $this->fromFrontend()->postJson("/api/invitations/{$token}/accept", $this->newAccount())
            ->assertConflict();
        $this->assertGuest();
        $this->assertSame(1, $existing->memberships()->count());
    }

    public function test_a_logged_in_user_joins_a_second_firm_and_switches_to_it(): void
    {
        $owner = $this->member(Role::Owner);
        $existing = $this->member(Role::Owner);
        $originalFirmId = $existing->current_firm_id;
        [, $token] = $this->invitation($owner, $existing->email, Role::Paralegal);

        $this->actingAs($existing)->postJson("/api/invitations/{$token}/accept")->assertOk();

        $existing->refresh();
        $this->assertSame($owner->current_firm_id, $existing->current_firm_id);
        $this->assertEqualsCanonicalizing([$originalFirmId, $owner->current_firm_id], $existing->firms()->pluck('firms.id')->all());
        $this->assertSame(Role::Paralegal, $existing->load('memberships')->currentRole());
    }

    public function test_an_invitation_cannot_be_accepted_while_logged_in_as_someone_else(): void
    {
        $owner = $this->member(Role::Owner);
        $someoneElse = $this->member(Role::Lawyer);
        [$invitation, $token] = $this->invitation($owner, 'riley@example.test');

        $this->actingAs($someoneElse)->postJson("/api/invitations/{$token}/accept", $this->newAccount())
            ->assertConflict();

        $this->assertNull($invitation->fresh()->accepted_at);
        $this->assertDatabaseMissing('users', ['email' => 'riley@example.test']);
    }

    public function test_a_new_account_needs_a_name_and_a_long_password(): void
    {
        [, $token] = $this->invitation($this->member(Role::Owner));

        $this->fromFrontend()->postJson("/api/invitations/{$token}/accept", ['password' => 'short', 'password_confirmation' => 'short'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'password']);

        $this->assertGuest();
    }
}
