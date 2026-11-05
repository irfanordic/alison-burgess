<?php

namespace Tests\Feature;

use App\Enums\ConflictDecision;
use App\Enums\ParticipantRole;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\ConflictCheck;
use App\Models\Contact;
use App\Models\Deadline;
use App\Models\Matter;
use App\Models\User;
use App\Support\BusinessDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MatterTest extends TestCase
{
    use RefreshDatabase;

    private User $paralegal;

    private Contact $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->paralegal = $this->member(Role::Paralegal);
        $this->client = Contact::factory()->for($this->paralegal->currentFirm)->create(['first_name' => 'Elena', 'last_name' => 'Rivera']);
        $this->actingAs($this->paralegal);
    }

    private function open(array $overrides = [])
    {
        return $this->postJson('/api/matters', array_merge([
            'title' => 'Estate plan — Elena Rivera',
            'practice_area' => 'estate_planning',
            'payer_type' => 'private_flat_fee',
            'client_contact_id' => $this->client->id,
        ], $overrides));
    }

    /** A matter in the current firm with Elena as its client. */
    private function matter(array $attributes = []): Matter
    {
        $matter = Matter::factory()->for($this->paralegal->currentFirm)->create($attributes);
        $matter->participants()->create(['contact_id' => $this->client->id, 'role' => ParticipantRole::Client]);

        return $matter;
    }

    public function test_opening_a_matter_numbers_it_and_adds_the_client(): void
    {
        $year = BusinessDate::now()->year;

        $this->open()
            ->assertCreated()
            ->assertJsonPath('data.reference', "{$year}-0001")
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.opened_on', BusinessDate::today())
            ->assertJsonPath('data.participants.0.role', 'client')
            ->assertJsonPath('data.participants.0.contact.display_name', 'Elena Rivera');

        $this->open(['title' => 'Second'])->assertJsonPath('data.reference', "{$year}-0002");
        $this->assertDatabaseHas('audit_logs', ['action' => 'matter.opened', 'firm_id' => $this->paralegal->current_firm_id]);
    }

    public function test_numbering_is_per_firm_and_restarts_each_year(): void
    {
        $this->open();
        $this->open(['opened_on' => BusinessDate::now()->subYear()->format('Y-m-d')])
            ->assertJsonPath('data.reference', BusinessDate::now()->subYear()->year.'-0001');

        $otherOwner = $this->member(Role::Owner);
        $otherClient = Contact::factory()->for($otherOwner->currentFirm)->create();
        $this->actingAs($otherOwner)
            ->postJson('/api/matters', [
                'title' => 'Theirs', 'practice_area' => 'probate', 'payer_type' => 'private_hourly', 'client_contact_id' => $otherClient->id,
            ])
            ->assertJsonPath('data.reference', BusinessDate::now()->year.'-0001');
    }

    public function test_required_fields(): void
    {
        $this->postJson('/api/matters', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'practice_area', 'payer_type', 'client_contact_id' => 'Choose the client for this matter.']);
    }

    public function test_another_firms_contact_cannot_be_used_as_the_client(): void
    {
        $theirs = Contact::factory()->for($this->member(Role::Owner)->currentFirm)->create();

        $this->open(['client_contact_id' => $theirs->id])
            ->assertJsonValidationErrors(['client_contact_id' => 'Choose a client from your contacts.']);
        $this->assertDatabaseCount('matters', 0);
    }

    public function test_the_responsible_person_must_belong_to_the_firm(): void
    {
        $outsider = $this->member(Role::Lawyer);

        $this->open(['responsible_user_id' => $outsider->id])
            ->assertJsonValidationErrors(['responsible_user_id' => 'The responsible person must be a member of your firm.']);

        $colleague = $this->member(Role::Lawyer, $this->paralegal->currentFirm);
        $this->open(['responsible_user_id' => $colleague->id])
            ->assertCreated()
            ->assertJsonPath('data.responsible_user.name', $colleague->name);
    }

    public function test_only_a_cleared_or_waived_conflict_check_can_be_linked(): void
    {
        $firm = $this->paralegal->currentFirm;
        $undecided = ConflictCheck::factory()->for($firm)->create(['created_by' => $this->paralegal->id]);
        $declined = ConflictCheck::factory()->for($firm)->create(['created_by' => $this->paralegal->id]);
        $declined->forceFill(['decision' => ConflictDecision::Conflict])->save();
        $cleared = ConflictCheck::factory()->for($firm)->create(['created_by' => $this->paralegal->id]);
        $cleared->forceFill(['decision' => ConflictDecision::Clear])->save();

        foreach ([$undecided, $declined] as $check) {
            $this->open(['conflict_check_id' => $check->id])
                ->assertJsonValidationErrors(['conflict_check_id' => 'Only a conflict check decided as clear or waived can be linked.']);
        }

        $this->open(['conflict_check_id' => $cleared->id])
            ->assertCreated()
            ->assertJsonPath('data.conflict_check.decision', 'clear');
    }

    public function test_the_list_shows_open_matters_by_default_and_can_filter_and_search(): void
    {
        $this->matter(['title' => 'Will for Elena']);
        $this->matter(['title' => 'Old probate', 'practice_area' => 'probate'])->forceFill(['status' => 'closed'])->save();
        $this->matter(['title' => 'Guardianship defense', 'practice_area' => 'guardianship']);

        $this->getJson('/api/matters')->assertJsonCount(2, 'data')->assertJsonPath('data.0.clients', ['Elena Rivera']);
        $this->getJson('/api/matters?status=closed')->assertJsonPath('data.*.title', ['Old probate']);
        $this->getJson('/api/matters?status=all&practice_area=guardianship')->assertJsonPath('data.*.title', ['Guardianship defense']);
        $this->getJson('/api/matters?status=all&q=rivera')->assertJsonCount(3, 'data');
        $this->getJson('/api/matters?q=will')->assertJsonPath('data.*.title', ['Will for Elena']);
    }

    public function test_another_firms_matters_look_like_they_do_not_exist(): void
    {
        $owner = $this->member(Role::Owner);
        $theirs = Matter::factory()->for($owner->currentFirm)->create();

        $this->getJson('/api/matters?status=all')->assertJsonCount(0, 'data');
        $this->getJson("/api/matters/{$theirs->id}")->assertNotFound();
        $this->putJson("/api/matters/{$theirs->id}", ['title' => 'x', 'practice_area' => 'probate', 'payer_type' => 'private_hourly'])->assertNotFound();
        $this->postJson("/api/matters/{$theirs->id}/close", ['closing_reason' => 'x'])->assertNotFound();
    }

    public function test_an_edit_records_only_what_changed(): void
    {
        $matter = $this->matter(['title' => 'Estate plan']);

        $this->putJson("/api/matters/{$matter->id}", [
            'title' => 'Estate plan and trust', 'practice_area' => 'estate_planning', 'payer_type' => 'private_flat_fee',
        ])->assertOk()->assertJsonPath('data.title', 'Estate plan and trust');

        $log = AuditLog::where('action', 'matter.updated')->sole();
        $this->assertSame(['title' => 'Estate plan'], $log->before);
        $this->assertSame(['title' => 'Estate plan and trust'], $log->after);
    }

    public function test_closing_needs_a_reason_and_happens_once(): void
    {
        $matter = $this->matter(['opened_on' => BusinessDate::now()->subDays(10)->format('Y-m-d')]);

        $this->postJson("/api/matters/{$matter->id}/close", [])
            ->assertJsonValidationErrors(['closing_reason' => 'Give a reason for closing (e.g. "Plan signed", "Petition dismissed").']);

        $this->postJson("/api/matters/{$matter->id}/close", ['closing_reason' => 'Plan signed', 'closed_on' => BusinessDate::now()->subDays(20)->format('Y-m-d')])
            ->assertJsonValidationErrors(['closed_on' => 'A matter can’t close before it opened.']);

        $this->postJson("/api/matters/{$matter->id}/close", ['closing_reason' => 'Plan signed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'closed')
            ->assertJsonPath('data.closing_reason', 'Plan signed')
            ->assertJsonPath('data.closed_on', BusinessDate::today());

        $this->postJson("/api/matters/{$matter->id}/close", ['closing_reason' => 'Again'])->assertConflict();
        $this->assertDatabaseHas('audit_logs', ['action' => 'matter.closed', 'subject_id' => $matter->id]);
    }

    public function test_a_contact_page_lists_every_matter_and_role(): void
    {
        $matter = $this->matter(['title' => 'Estate plan']);
        $matter->forceFill(['status' => 'closed'])->save();
        $guardianship = $this->matter(['title' => 'Guardianship defense', 'practice_area' => 'guardianship']);
        $guardianship->participants()->create(['contact_id' => $this->client->id, 'role' => ParticipantRole::Respondent]);

        $this->getJson("/api/contacts/{$this->client->id}")
            ->assertOk()
            ->assertJsonCount(3, 'data.matters')
            ->assertJsonPath('data.matters.0.role_label', 'Respondent')
            ->assertJsonPath('data.matters.0.title', 'Guardianship defense');
    }

    public function test_conflict_check_results_show_each_matchs_roles(): void
    {
        $this->matter(['title' => 'Estate plan'])->forceFill(['status' => 'closed'])->save();

        $this->postJson('/api/conflict-checks', ['parties' => [['name' => 'Elena Rivera']]])
            ->assertCreated()
            ->assertJsonPath('data.results.0.hits.0.matters.0.role', 'Client')
            ->assertJsonPath('data.results.0.hits.0.matters.0.status', 'closed');
    }

    public function test_dates_default_to_today_in_massachusetts_not_utc(): void
    {
        // 02:30 UTC on Oct 30 is still 10:30 PM on Oct 29 in Boston.
        $this->travelTo(Carbon::parse('2026-10-30 02:30:00', 'UTC'));

        $matter = $this->open()->assertCreated()->assertJsonPath('data.opened_on', '2026-10-29')->json('data.id');

        $this->postJson("/api/matters/{$matter}/close", ['closing_reason' => 'Done'])
            ->assertJsonPath('data.closed_on', '2026-10-29');

        // "Tomorrow" in Boston is still rejected, even though UTC already says Oct 30.
        $this->open(['opened_on' => '2026-10-30'])->assertJsonValidationErrors(['opened_on']);
    }

    public function test_before_closing_you_see_what_is_still_open(): void
    {
        $matter = $this->matter(['payer_type' => 'private_hourly']);
        $today = BusinessDate::today();
        $deadline = fn (?string $due) => (new Deadline(['title' => 'File inventory', 'owner' => 'us', 'due_on' => $due]))->forceFill(['firm_id' => $matter->firm_id, 'matter_id' => $matter->id])->save();
        $deadline(BusinessDate::now()->addDays(5)->format('Y-m-d'));
        $deadline(null); // waiting for a date still counts
        $deadline(BusinessDate::now()->subDays(5)->format('Y-m-d')); // already past: not "still ahead"
        $this->postJson("/api/matters/{$matter->id}/tasks", ['title' => 'Send closing letter'])->assertCreated();
        $this->postJson("/api/matters/{$matter->id}/events", ['kind' => 'hearing', 'title' => 'Final hearing', 'date' => BusinessDate::now()->addDays(3)->format('Y-m-d')])->assertCreated();
        $this->postJson('/api/time-entries', ['matter_id' => $matter->id, 'worked_on' => $today, 'minutes' => 30, 'description' => 'Final review', 'billable' => true])->assertCreated();
        $this->postJson('/api/timer', ['matter_id' => $matter->id])->assertCreated();

        $this->getJson("/api/matters/{$matter->id}/close-check")
            ->assertOk()
            ->assertJsonPath('data.upcoming_deadlines', 2)
            ->assertJsonPath('data.open_tasks', 1)
            ->assertJsonPath('data.upcoming_events', 1)
            ->assertJsonPath('data.running_timers', 1)
            ->assertJsonPath('data.unbilled_minutes', 30)
            // A paralegal doesn't see money.
            ->assertJsonPath('data.unbilled_cents', null)
            ->assertJsonPath('data.draft_invoices', null);

        $lawyer = $this->member(Role::Lawyer, $this->paralegal->currentFirm);
        $this->actingAs($lawyer)->getJson("/api/matters/{$matter->id}/close-check")
            ->assertJsonPath('data.draft_invoices', 0)
            ->assertJsonPath('data.unbilled_cents', fn ($cents) => is_int($cents)); // no rate set up in tests, so $0, but a number
    }

    public function test_a_closed_matter_can_be_reopened(): void
    {
        $matter = $this->matter();
        $this->postJson("/api/matters/{$matter->id}/close", ['closing_reason' => 'Petition dismissed'])->assertOk();

        $this->postJson("/api/matters/{$matter->id}/reopen")
            ->assertOk()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.closing_reason', null)
            ->assertJsonPath('data.closed_on', null);

        $log = AuditLog::where('action', 'matter.reopened')->sole();
        $this->assertSame('Petition dismissed', $log->before['closing_reason']);
        $this->postJson("/api/matters/{$matter->id}/reopen")->assertConflict();
    }

    public function test_another_firms_matter_cannot_be_checked_or_reopened(): void
    {
        $theirs = Matter::factory()->for($this->member(Role::Owner)->currentFirm)->create();

        $this->getJson("/api/matters/{$theirs->id}/close-check")->assertNotFound();
        $this->postJson("/api/matters/{$theirs->id}/reopen")->assertNotFound();
    }
}
