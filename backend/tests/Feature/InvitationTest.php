<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Mail\InvitationMail;
use App\Models\Firm;
use App\Models\Invitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

class InvitationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_an_owner_can_invite_someone_and_only_the_token_hash_is_stored(): void
    {
        $owner = $this->member(Role::Owner);

        $response = $this->actingAs($owner)
            ->postJson('/api/invitations', ['email' => '  Sam.Lee@Example.TEST ', 'role' => 'lawyer'])
            ->assertCreated()
            ->assertJsonPath('data.email', 'sam.lee@example.test')
            ->assertJsonPath('data.role', 'lawyer')
            ->assertJsonMissingPath('data.token_hash');

        $acceptUrl = $response->json('accept_url');
        $token = basename($acceptUrl);
        $this->assertStringStartsWith(config('app.frontend_url').'/invitations/', $acceptUrl);

        $invitation = Invitation::sole();
        $this->assertSame($owner->current_firm_id, $invitation->firm_id);
        $this->assertSame(hash('sha256', $token), $invitation->token_hash);
        $this->assertDatabaseMissing('invitations', ['token_hash' => $token]);

        Mail::assertSent(InvitationMail::class, fn (InvitationMail $mail) => $mail->hasTo('sam.lee@example.test') && $mail->acceptUrl === $acceptUrl);
        $this->assertDatabaseHas('audit_logs', ['action' => 'invitation.created', 'firm_id' => $owner->current_firm_id]);
    }

    #[DataProvider('rolesThatCannotInvite')]
    public function test_only_owners_can_invite(Role $role): void
    {
        $this->actingAs($this->member($role))
            ->postJson('/api/invitations', ['email' => 'x@example.test', 'role' => 'paralegal'])
            ->assertForbidden();

        $this->assertDatabaseCount('invitations', 0);
        Mail::assertNothingSent();
    }

    public static function rolesThatCannotInvite(): array
    {
        return ['lawyer' => [Role::Lawyer], 'paralegal' => [Role::Paralegal]];
    }

    public function test_guests_cannot_invite(): void
    {
        $this->postJson('/api/invitations', ['email' => 'x@example.test', 'role' => 'paralegal'])->assertUnauthorized();
    }

    public function test_email_and_role_are_required(): void
    {
        $this->actingAs($this->member(Role::Owner))
            ->postJson('/api/invitations', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'role']);
    }

    public function test_nobody_can_be_invited_as_an_owner(): void
    {
        $this->actingAs($this->member(Role::Owner))
            ->postJson('/api/invitations', ['email' => 'x@example.test', 'role' => 'owner'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role']);
    }

    public function test_existing_members_and_pending_invitees_cannot_be_invited_again(): void
    {
        $owner = $this->member(Role::Owner);
        $colleague = $this->member(Role::Lawyer, $owner->currentFirm);
        $this->invitation($owner, 'pending@example.test');
        $this->actingAs($owner);

        $this->postJson('/api/invitations', ['email' => strtoupper($colleague->email), 'role' => 'paralegal'])
            ->assertJsonValidationErrors(['email' => 'This person is already a member of your firm.']);

        $this->postJson('/api/invitations', ['email' => 'pending@example.test', 'role' => 'paralegal'])
            ->assertJsonValidationErrors(['email' => 'This person already has a pending invitation.']);
    }

    public function test_the_firm_cannot_be_chosen_through_the_request(): void
    {
        $owner = $this->member(Role::Owner);
        $otherFirm = Firm::factory()->create();

        $this->actingAs($owner)
            ->postJson('/api/invitations', ['email' => 'x@example.test', 'role' => 'paralegal', 'firm_id' => $otherFirm->id])
            ->assertCreated();

        $this->assertSame($owner->current_firm_id, Invitation::sole()->firm_id);
    }

    public function test_the_team_list_shows_only_the_current_firm_and_hides_invitations_from_non_owners(): void
    {
        $owner = $this->member(Role::Owner);
        $paralegal = $this->member(Role::Paralegal, $owner->currentFirm);
        $outsider = $this->member(Role::Owner);
        $this->invitation($owner, 'ours@example.test');
        $this->invitation($outsider, 'theirs@example.test');

        $this->actingAs($owner)->getJson('/api/members')
            ->assertOk()
            ->assertJsonCount(2, 'members')
            ->assertJsonMissing(['email' => $outsider->email])
            ->assertJsonCount(1, 'invitations')
            ->assertJsonPath('invitations.0.email', 'ours@example.test');

        $this->actingAs($paralegal)->getJson('/api/members')
            ->assertOk()
            ->assertJsonCount(2, 'members')
            ->assertJsonPath('invitations', null);
    }

    public function test_a_failed_email_withdraws_the_invitation_so_the_owner_can_try_again(): void
    {
        $owner = $this->member(Role::Owner);
        $this->useBrokenMailServer();

        $this->actingAs($owner)
            ->postJson('/api/invitations', ['email' => 'sam.lee@example.test', 'role' => 'lawyer'])
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'We couldn’t send the invitation email. Please try again.');

        $this->assertSame(0, Invitation::query()->pending()->count());
        $this->assertNotNull(Invitation::sole()->revoked_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'invitation.email_failed', 'firm_id' => $owner->current_firm_id]);

        // The mail server is back: the same invite now goes through.
        Mail::fake();
        $this->postJson('/api/invitations', ['email' => 'sam.lee@example.test', 'role' => 'lawyer'])->assertCreated();

        $this->assertSame(1, Invitation::query()->pending()->count());
        Mail::assertSent(InvitationMail::class, fn (InvitationMail $mail) => $mail->hasTo('sam.lee@example.test'));
    }

    public function test_an_owner_can_cancel_a_pending_invitation(): void
    {
        $owner = $this->member(Role::Owner);
        [$invitation, $token] = $this->invitation($owner, 'sam.lee@example.test');

        $this->actingAs($owner)->deleteJson("/api/invitations/{$invitation->id}")->assertNoContent();

        $this->assertNotNull($invitation->fresh()->revoked_at);
        $this->assertNull(Invitation::findUsableByToken($token), 'the link must stop working');
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'invitation.revoked',
            'subject_id' => $invitation->id,
            'firm_id' => $owner->current_firm_id,
        ]);
        $this->getJson('/api/members')->assertJsonCount(0, 'invitations');

        // Cancelling frees the email address for a fresh invitation.
        $this->postJson('/api/invitations', ['email' => 'sam.lee@example.test', 'role' => 'lawyer'])->assertCreated();
    }

    #[DataProvider('rolesThatCannotInvite')]
    public function test_only_owners_can_cancel_invitations(Role $role): void
    {
        $owner = $this->member(Role::Owner);
        [$invitation] = $this->invitation($owner);

        $this->actingAs($this->member($role, $owner->currentFirm))
            ->deleteJson("/api/invitations/{$invitation->id}")
            ->assertForbidden();

        $this->assertNull($invitation->fresh()->revoked_at);
    }

    public function test_an_owner_cannot_cancel_another_firms_invitation(): void
    {
        $owner = $this->member(Role::Owner);
        [$theirs] = $this->invitation($this->member(Role::Owner));

        $this->actingAs($owner)->deleteJson("/api/invitations/{$theirs->id}")->assertNotFound();

        $this->assertNull($theirs->fresh()->revoked_at);
    }

    public function test_an_accepted_invitation_cannot_be_cancelled(): void
    {
        $owner = $this->member(Role::Owner);
        [$invitation] = $this->invitation($owner);
        $invitation->forceFill(['accepted_at' => now()])->save();

        $this->actingAs($owner)->deleteJson("/api/invitations/{$invitation->id}")->assertConflict();

        $this->assertNull($invitation->fresh()->revoked_at);
    }

    /** Swap the fake mailer for one whose server always times out, like staging did. */
    private function useBrokenMailServer(): void
    {
        Mail::swap(new MailManager($this->app));
        Mail::extend('broken', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new TransportException('Connection could not be established with host "smtp.example.test:465": Connection timed out');
            }

            public function __toString(): string
            {
                return 'broken://';
            }
        });
        config(['mail.mailers.broken' => ['transport' => 'broken'], 'mail.default' => 'broken']);
    }

    public function test_the_email_escapes_names_supplied_by_users(): void
    {
        $owner = $this->member(Role::Owner);
        $owner->currentFirm->update(['name' => "O'Hara <script>alert('x')</script> Law"]);
        [$invitation] = $this->invitation($owner);

        $html = (new InvitationMail($invitation->load('firm', 'inviter'), 'https://example.test/invitations/abc'))->render();

        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString("<script>alert('x')</script>", $html);
    }
}
