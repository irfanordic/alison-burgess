<?php

namespace Tests\Feature;

use App\Actions\MoveMatterToStage;
use App\Enums\ParticipantRole;
use App\Enums\PracticeArea;
use App\Enums\Role;
use App\Models\Contact;
use App\Models\Matter;
use App\Models\Stage;
use App\Models\StageChange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PipelineTest extends TestCase
{
    use RefreshDatabase;

    private User $paralegal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->paralegal = $this->member(Role::Paralegal);
        $this->actingAs($this->paralegal);
    }

    private function stage(string $name, PracticeArea $area = PracticeArea::Probate): Stage
    {
        return Stage::query()->forArea($area)->where('name', $name)->sole();
    }

    private function matter(PracticeArea $area = PracticeArea::Probate, array $attributes = []): Matter
    {
        $matter = Matter::factory()->for($this->paralegal->currentFirm)->create(['practice_area' => $area] + $attributes);
        $client = Contact::factory()->for($this->paralegal->currentFirm)->create();
        $matter->participants()->create(['contact_id' => $client->id, 'role' => ParticipantRole::Client]);

        return $matter;
    }

    public function test_a_new_firm_starts_with_the_default_stages(): void
    {
        $this->assertSame(
            ['Intake', 'Appointment', 'Accounting', 'Litigation'],
            Stage::query()->forArea(PracticeArea::Probate)->pluck('name')->all(),
        );
    }

    public function test_a_new_matter_starts_in_the_first_stage_and_history_records_it(): void
    {
        $matter = $this->matter();

        $this->assertSame($this->stage('Intake')->id, $matter->stage_id);
        $change = StageChange::where('matter_id', $matter->id)->sole();
        $this->assertNull($change->from_name);
        $this->assertSame('Intake', $change->to_name);
        $this->assertSame($this->paralegal->id, $change->changed_by);
    }

    public function test_the_board_shows_this_areas_open_matters_under_ordered_stages(): void
    {
        $open = $this->matter(attributes: ['title' => 'Estate of Chen']);
        $this->matter(attributes: ['title' => 'Closed one'])->forceFill(['status' => 'closed'])->save();
        $this->matter(PracticeArea::Guardianship, ['title' => 'Other area']);
        Matter::factory()->for($this->member(Role::Owner)->currentFirm)->create(['practice_area' => PracticeArea::Probate, 'title' => 'Other firm']);

        $this->getJson('/api/pipelines/probate')
            ->assertOk()
            ->assertJsonPath('stages.*.name', ['Intake', 'Appointment', 'Accounting', 'Litigation'])
            ->assertJsonPath('matters.*.title', ['Estate of Chen'])
            ->assertJsonPath('matters.0.stage_id', $open->stage_id)
            ->assertJsonPath('matters.0.clients', [$open->participants()->first()->contact->display_name]);
    }

    public function test_an_unknown_practice_area_is_not_found(): void
    {
        $this->getJson('/api/pipelines/tax-law')->assertNotFound();
    }

    public function test_moving_a_matter_records_history_and_an_audit_entry(): void
    {
        $matter = $this->matter();

        $this->postJson("/api/matters/{$matter->id}/stage", ['stage_id' => $this->stage('Appointment')->id])
            ->assertOk()
            ->assertJsonPath('data.stage.name', 'Appointment')
            ->assertJsonPath('data.stage_history.0.from', 'Intake')
            ->assertJsonPath('data.stage_history.0.to', 'Appointment')
            ->assertJsonPath('data.stage_history.0.by', $this->paralegal->name);

        $this->assertDatabaseHas('audit_logs', ['action' => 'matter.stage_changed', 'subject_id' => $matter->id]);
    }

    public function test_moving_to_the_current_stage_records_nothing(): void
    {
        $matter = $this->matter();

        $this->postJson("/api/matters/{$matter->id}/stage", ['stage_id' => $matter->stage_id])->assertOk();

        $this->assertSame(1, StageChange::where('matter_id', $matter->id)->count());
    }

    public function test_a_stage_from_another_practice_area_or_firm_is_rejected(): void
    {
        $matter = $this->matter();
        $otherArea = $this->stage('Hearing', PracticeArea::Guardianship);
        $otherFirmsStage = Stage::withoutGlobalScopes()->where('firm_id', $this->member(Role::Owner)->current_firm_id)->first();

        foreach ([$otherArea, $otherFirmsStage] as $stage) {
            $this->postJson("/api/matters/{$matter->id}/stage", ['stage_id' => $stage->id])
                ->assertJsonValidationErrors(['stage_id' => 'Choose a stage from this matter’s practice area.']);
        }

        $this->assertSame($this->stage('Intake')->id, $matter->fresh()->stage_id);
    }

    public function test_closed_and_other_firms_matters_cannot_be_moved(): void
    {
        $closed = $this->matter();
        $closed->forceFill(['status' => 'closed'])->save();
        $this->postJson("/api/matters/{$closed->id}/stage", ['stage_id' => $this->stage('Appointment')->id])->assertConflict();

        $theirs = Matter::factory()->for($this->member(Role::Owner)->currentFirm)->create();
        $this->postJson("/api/matters/{$theirs->id}/stage", ['stage_id' => $this->stage('Appointment')->id])->assertNotFound();
    }

    public function test_changing_the_practice_area_moves_the_matter_to_that_areas_first_stage(): void
    {
        $matter = $this->matter();

        $this->putJson("/api/matters/{$matter->id}", ['title' => $matter->title, 'practice_area' => 'guardianship', 'payer_type' => 'private_hourly'])
            ->assertOk()
            ->assertJsonPath('data.stage.name', 'Assigned');
    }

    public function test_history_keeps_the_old_stage_name_after_a_rename(): void
    {
        $matter = $this->matter();
        $this->postJson("/api/matters/{$matter->id}/stage", ['stage_id' => $this->stage('Appointment')->id]);

        $this->stage('Appointment')->update(['name' => 'PR appointed']);

        $this->getJson("/api/matters/{$matter->id}")
            ->assertJsonPath('data.stage.name', 'PR appointed')
            ->assertJsonPath('data.stage_history.0.to', 'Appointment');
    }

    public function test_days_in_stage_counts_calendar_days_in_massachusetts(): void
    {
        // Moved at 11 PM Boston time on Oct 28 (03:00 UTC Oct 29)…
        $this->travelTo(Carbon::parse('2026-10-29 03:00:00', 'UTC'));
        $matter = $this->matter();
        $this->postJson("/api/matters/{$matter->id}/stage", ['stage_id' => $this->stage('Appointment')->id]);

        // …so at 9 AM Boston on Oct 29 it has been in the stage 1 calendar day.
        $this->travelTo(Carbon::parse('2026-10-29 13:00:00', 'UTC'));
        $this->getJson('/api/pipelines/probate')->assertJsonPath('matters.0.days_in_stage', 1);
    }

    public function test_a_move_without_a_logged_in_user_still_records_where_it_came_from(): void
    {
        $matter = $this->matter();
        $appointment = $this->stage('Appointment');
        auth()->guard('web')->logout(); // like a seeder or a queued job

        app(MoveMatterToStage::class)->handle($matter, $appointment, null);

        $change = StageChange::withoutGlobalScopes()->where('matter_id', $matter->id)->latest('id')->first();
        $this->assertSame('Intake', $change->from_name);
        $this->assertSame('Appointment', $change->to_name);
    }
}
