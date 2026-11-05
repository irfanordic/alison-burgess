<?php

namespace Tests\Feature;

use App\Actions\MoveMatterToStage;
use App\Enums\PracticeArea;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Deadline;
use App\Models\DeadlineRule;
use App\Models\Matter;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class DeadlineTest extends TestCase
{
    use RefreshDatabase;

    private User $lawyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lawyer = $this->member(Role::Lawyer);
        $this->actingAs($this->lawyer);
    }

    private function matter(PracticeArea $area = PracticeArea::MentalHealth, ?User $user = null): Matter
    {
        return Matter::factory()->for(($user ?? $this->lawyer)->currentFirm)->create(['practice_area' => $area]);
    }

    private function stage(string $name, PracticeArea $area): Stage
    {
        return Stage::query()->forArea($area)->where('name', $name)->sole();
    }

    private function commitmentDeadline(Matter $matter): Deadline
    {
        return $matter->deadlines()->where('title', 'Commitment hearing must begin')->sole();
    }

    public function test_a_new_firm_gets_the_starter_rules_unverified(): void
    {
        $rules = DeadlineRule::query()->with('stage')->orderBy('id')->get();

        $this->assertCount(6, $rules);
        $this->assertTrue($rules->every(fn ($rule) => $rule->verified_at === null));
        $this->assertSame('Assigned', $rules->firstWhere('name', 'Commitment hearing must begin')->stage->name);
    }

    public function test_a_new_commitment_matter_asks_for_the_petition_date(): void
    {
        $matter = $this->matter();

        $this->getJson("/api/matters/{$matter->id}/deadlines")
            ->assertOk()
            ->assertJsonPath('key_dates.*.key', ['petition_filed', 'recommitment_petition_filed'])
            ->assertJsonPath('key_dates.0.date', null)
            ->assertJsonCount(1, 'deadlines')
            ->assertJsonPath('deadlines.0.title', 'Commitment hearing must begin')
            ->assertJsonPath('deadlines.0.status', 'needs_date')
            ->assertJsonPath('deadlines.0.rule_summary', '5 business days after petition filed')
            ->assertJsonPath('deadlines.0.rule_verified', false);
    }

    public function test_entering_the_petition_date_computes_the_hearing_deadline(): void
    {
        Carbon::setTestNow('2026-11-06 15:00:00');
        $matter = $this->matter();

        $this->putJson("/api/matters/{$matter->id}/key-dates/petition_filed", ['date' => '2026-11-06'])
            ->assertOk()
            ->assertJsonPath('key_dates.0.date', '2026-11-06')
            ->assertJsonPath('deadlines.0.status', 'unconfirmed')
            ->assertJsonPath('deadlines.0.due_on', '2026-11-16')
            ->assertJsonPath('deadlines.0.days_until', 10)
            ->assertJsonPath('deadlines.0.trigger_date', '2026-11-06')
            ->assertJsonPath('deadlines.0.skipped.2', ['date' => '2026-11-11', 'reason' => 'Veterans Day'])
            ->assertJsonPath('deadlines.0.source_citation', 'G.L. c.123 §7(c); Mass. R. Civ. P. 6(a)');

        $this->assertDatabaseHas('audit_logs', ['action' => 'matter.key_date_set', 'subject_id' => $matter->id, 'user_id' => $this->lawyer->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'deadline.recalculated', 'subject_id' => $this->commitmentDeadline($matter)->id]);
    }

    public function test_a_date_only_rule_is_added_when_its_date_is_entered(): void
    {
        $matter = $this->matter();

        $this->putJson("/api/matters/{$matter->id}/key-dates/recommitment_petition_filed", ['date' => '2026-11-02'])
            ->assertOk()
            ->assertJsonCount(2, 'deadlines')
            ->assertJsonPath('deadlines.1.title', 'Recommitment hearing')
            ->assertJsonPath('deadlines.1.due_on', '2026-11-16'); // 14 calendar days, a Monday
    }

    public function test_changing_the_date_moves_an_unconfirmed_deadline(): void
    {
        $matter = $this->matter();
        $this->putJson("/api/matters/{$matter->id}/key-dates/petition_filed", ['date' => '2026-11-06']);

        $this->putJson("/api/matters/{$matter->id}/key-dates/petition_filed", ['date' => '2026-11-09'])
            ->assertJsonPath('deadlines.0.due_on', '2026-11-17')
            ->assertJsonPath('deadlines.0.status', 'unconfirmed');
    }

    public function test_changing_the_date_flags_a_confirmed_deadline_for_review_without_moving_it(): void
    {
        $matter = $this->matter();
        $this->putJson("/api/matters/{$matter->id}/key-dates/petition_filed", ['date' => '2026-11-06']);
        $deadline = $this->commitmentDeadline($matter);
        $this->postJson("/api/deadlines/{$deadline->id}/confirm")->assertOk()->assertJsonPath('data.status', 'confirmed');

        $this->putJson("/api/matters/{$matter->id}/key-dates/petition_filed", ['date' => '2026-11-09'])
            ->assertJsonPath('deadlines.0.status', 'needs_review')
            ->assertJsonPath('deadlines.0.due_on', '2026-11-16')      // still the date the lawyer confirmed
            ->assertJsonPath('deadlines.0.computed_on', '2026-11-17')  // what the rule says now
            ->assertJsonPath('deadlines.0.adjusted', false);           // the lawyer didn't choose a different date

        // Confirming again accepts the new answer and clears the flag.
        $this->postJson("/api/deadlines/{$deadline->id}/confirm")
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.due_on', '2026-11-17');
    }

    public function test_entering_a_stage_adds_its_deadlines_once(): void
    {
        $matter = $this->matter(PracticeArea::Probate);
        $move = app(MoveMatterToStage::class);

        $move->handle($matter, $this->stage('Appointment', PracticeArea::Probate), $this->lawyer);
        $move->handle($matter, $this->stage('Accounting', PracticeArea::Probate), $this->lawyer);
        $move->handle($matter, $this->stage('Appointment', PracticeArea::Probate), $this->lawyer);

        $this->assertSame(['Publish notice of appointment'], $matter->deadlines()->pluck('title')->all());
    }

    public function test_it_works_without_a_logged_in_user(): void
    {
        // Seeders and (soon) queued jobs have no current user, so the tenant scope matches nothing.
        $firm = $this->lawyer->currentFirm;
        Auth::logout();

        $matter = Matter::factory()->for($firm)->create(['practice_area' => PracticeArea::Guardianship]);
        $postDecree = Stage::withoutGlobalScopes()->where('firm_id', $firm->id)->where('name', 'Post-decree')->sole();
        app(MoveMatterToStage::class)->handle($matter, $postDecree, null);

        $deadline = Deadline::withoutGlobalScopes()->where('matter_id', $matter->id)->sole();
        $this->assertSame($firm->id, $deadline->firm_id);
        $this->assertSame('other_party', $deadline->owner->value);
        $this->assertSame($firm->id, AuditLog::withoutGlobalScopes()->where('action', 'deadline.created')->sole()->firm_id);
    }

    public function test_a_lawyer_can_adjust_the_date_but_must_say_why(): void
    {
        $matter = $this->matter();
        $this->putJson("/api/matters/{$matter->id}/key-dates/petition_filed", ['date' => '2026-11-06']);
        $deadline = $this->commitmentDeadline($matter);

        $this->postJson("/api/deadlines/{$deadline->id}/confirm", ['due_on' => '2026-11-13'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('adjustment_note');

        $this->postJson("/api/deadlines/{$deadline->id}/confirm", ['due_on' => '2026-11-13', 'adjustment_note' => 'Court scheduled the hearing early.'])
            ->assertOk()
            ->assertJsonPath('data.due_on', '2026-11-13')
            ->assertJsonPath('data.computed_on', '2026-11-16')
            ->assertJsonPath('data.adjusted', true)
            ->assertJsonPath('data.confirmed_by', $this->lawyer->name);

        $log = AuditLog::where('action', 'deadline.confirmed')->sole();
        $this->assertSame('2026-11-13', $log->after['due_on']);
        $this->assertSame('Court scheduled the hearing early.', $log->after['adjustment_note']);
    }

    public function test_a_paralegal_can_enter_dates_but_not_confirm(): void
    {
        $matter = $this->matter();
        $this->actingAs($this->member(Role::Paralegal, $this->lawyer->currentFirm));

        $this->putJson("/api/matters/{$matter->id}/key-dates/petition_filed", ['date' => '2026-11-06'])->assertOk();
        $this->postJson("/api/deadlines/{$this->commitmentDeadline($matter)->id}/confirm")->assertForbidden();
    }

    public function test_a_deadline_without_a_date_cannot_be_confirmed(): void
    {
        $matter = $this->matter();

        $this->postJson("/api/deadlines/{$this->commitmentDeadline($matter)->id}/confirm")->assertConflict();
    }

    public function test_a_missing_holiday_year_shows_an_error_instead_of_a_wrong_date(): void
    {
        $matter = $this->matter();

        $this->putJson("/api/matters/{$matter->id}/key-dates/petition_filed", ['date' => '2031-01-02'])
            ->assertOk()
            ->assertJsonPath('deadlines.0.due_on', null)
            ->assertJsonPath('deadlines.0.error', 'Court holidays for MA 2031 aren’t loaded yet, so this date can’t be calculated safely.');
    }

    public function test_editing_a_rule_does_not_change_existing_deadlines(): void
    {
        $matter = $this->matter();
        DeadlineRule::where('name', 'Commitment hearing must begin')->update(['offset_days' => 10]);

        // The deadline was made from the rule as it was (5 business days): a snapshot.
        $this->putJson("/api/matters/{$matter->id}/key-dates/petition_filed", ['date' => '2026-11-06'])
            ->assertJsonPath('deadlines.0.due_on', '2026-11-16');
    }

    public function test_a_closed_matters_dates_cannot_change(): void
    {
        $matter = $this->matter();
        $matter->forceFill(['status' => Matter::STATUS_CLOSED])->save();

        $this->putJson("/api/matters/{$matter->id}/key-dates/petition_filed", ['date' => '2026-11-06'])->assertConflict();
    }

    public function test_input_is_validated(): void
    {
        $matter = $this->matter();

        $this->putJson("/api/matters/{$matter->id}/key-dates/not_a_date_kind", ['date' => '2026-11-06'])->assertNotFound();
        $this->putJson("/api/matters/{$matter->id}/key-dates/petition_filed", ['date' => '11/06/2026'])
            ->assertJsonValidationErrors('date');
    }

    public function test_another_firms_matters_and_deadlines_are_not_found(): void
    {
        $other = $this->member(Role::Owner);
        $theirs = $this->matter(user: $other);
        $theirDeadline = Deadline::withoutGlobalScopes()->where('matter_id', $theirs->id)->sole();

        $this->getJson("/api/matters/{$theirs->id}/deadlines")->assertNotFound();
        $this->putJson("/api/matters/{$theirs->id}/key-dates/petition_filed", ['date' => '2026-11-06'])->assertNotFound();
        $this->postJson("/api/deadlines/{$theirDeadline->id}/confirm")->assertNotFound();
    }

    public function test_a_court_ordered_deadline_can_be_added_by_hand(): void
    {
        $matter = $this->matter(PracticeArea::Probate);

        $this->postJson("/api/matters/{$matter->id}/deadlines", [
            'title' => 'File the inventory',
            'due_on' => '2026-12-03',
            'owner' => 'us',
            'source_citation' => 'Court order of Nov 3',
        ])
            ->assertCreated()
            ->assertJsonPath('data.manual', true)
            ->assertJsonPath('data.status', 'confirmed') // a lawyer entered it
            ->assertJsonPath('data.due_on', '2026-12-03')
            ->assertJsonMissingPath('data.rule_verified');

        // It shows up wherever deadlines do: the matter, the dashboard, reminders.
        $this->getJson("/api/matters/{$matter->id}/deadlines")->assertJsonPath('deadlines.0.title', 'File the inventory');
        $this->assertDatabaseHas('audit_logs', ['action' => 'deadline.created']);
    }

    public function test_a_paralegals_hand_entered_deadline_waits_for_a_lawyer(): void
    {
        $matter = $this->matter(PracticeArea::Probate);
        $paralegal = $this->member(Role::Paralegal, $this->lawyer->currentFirm);

        $id = $this->actingAs($paralegal)
            ->postJson("/api/matters/{$matter->id}/deadlines", ['title' => 'Serve notice', 'due_on' => '2026-12-10', 'owner' => 'us'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'unconfirmed')
            ->json('data.id');

        $this->actingAs($this->lawyer)->postJson("/api/deadlines/{$id}/confirm")->assertOk()->assertJsonPath('data.status', 'confirmed');
    }

    public function test_hand_entered_deadlines_need_a_title_date_and_open_matter(): void
    {
        $matter = $this->matter(PracticeArea::Probate);

        $this->postJson("/api/matters/{$matter->id}/deadlines", ['owner' => 'us'])->assertJsonValidationErrors(['title', 'due_on']);

        $matter->forceFill(['status' => 'closed'])->save();
        $this->postJson("/api/matters/{$matter->id}/deadlines", ['title' => 'X', 'due_on' => '2026-12-03', 'owner' => 'us'])->assertConflict();
    }

    public function test_only_hand_entered_deadlines_can_be_removed(): void
    {
        $matter = $this->matter(PracticeArea::Probate);
        $id = $this->postJson("/api/matters/{$matter->id}/deadlines", ['title' => 'Typo', 'due_on' => '2026-12-03', 'owner' => 'us'])->json('data.id');

        // Confirmed (a lawyer entered it): a paralegal can't remove it.
        $paralegal = $this->member(Role::Paralegal, $this->lawyer->currentFirm);
        $this->actingAs($paralegal)->deleteJson("/api/deadlines/{$id}")->assertForbidden();
        $this->actingAs($this->lawyer)->deleteJson("/api/deadlines/{$id}")->assertNoContent();
        $this->assertDatabaseMissing('deadlines', ['id' => $id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'deadline.deleted']);

        $calculated = $this->commitmentDeadline($this->matter());
        $this->deleteJson("/api/deadlines/{$calculated->id}")->assertConflict();
    }

    public function test_another_firms_matter_cannot_get_deadlines(): void
    {
        $theirs = Matter::factory()->for($this->member(Role::Owner)->currentFirm)->create();

        $this->postJson("/api/matters/{$theirs->id}/deadlines", ['title' => 'X', 'due_on' => '2026-12-03', 'owner' => 'us'])->assertNotFound();
    }
}
