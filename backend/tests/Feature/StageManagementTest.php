<?php

namespace Tests\Feature;

use App\Enums\PracticeArea;
use App\Enums\Role;
use App\Models\Matter;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StageManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->member(Role::Owner);
        $this->actingAs($this->owner);
    }

    /** @return list<string> */
    private function probateStages(): array
    {
        return Stage::query()->forArea(PracticeArea::Probate)->pluck('name')->all();
    }

    private function stage(string $name): Stage
    {
        return Stage::query()->forArea(PracticeArea::Probate)->where('name', $name)->sole();
    }

    public function test_everyone_can_list_stages_with_how_many_open_matters_each_holds(): void
    {
        Matter::factory()->for($this->owner->currentFirm)->create(['practice_area' => PracticeArea::Probate]);
        $this->actingAs($this->member(Role::Paralegal, $this->owner->currentFirm));

        $response = $this->getJson('/api/stages')->assertOk();

        $intake = collect($response->json('data'))->firstWhere(fn ($stage) => $stage['practice_area'] === 'probate' && $stage['name'] === 'Intake');
        $this->assertSame(1, $intake['matter_count']);
    }

    public function test_an_owner_can_add_a_stage_at_the_end(): void
    {
        $this->postJson('/api/stages', ['practice_area' => 'probate', 'name' => 'Final account'])
            ->assertCreated()
            ->assertJsonPath('data.position', 5);

        $this->assertSame(['Intake', 'Appointment', 'Accounting', 'Litigation', 'Final account'], $this->probateStages());
        $this->assertDatabaseHas('audit_logs', ['action' => 'stage.created']);
    }

    public function test_names_are_unique_within_a_practice_area_only(): void
    {
        $this->postJson('/api/stages', ['practice_area' => 'probate', 'name' => 'Intake'])
            ->assertJsonValidationErrors(['name' => 'This practice area already has a stage with that name.']);

        // "Hearing" exists in guardianship, but probate may have its own.
        $this->postJson('/api/stages', ['practice_area' => 'probate', 'name' => 'Hearing'])->assertCreated();
    }

    public function test_an_owner_can_rename_a_stage(): void
    {
        $this->putJson("/api/stages/{$this->stage('Appointment')->id}", ['name' => 'PR appointed'])
            ->assertOk()
            ->assertJsonPath('data.name', 'PR appointed');

        $this->assertDatabaseHas('audit_logs', ['action' => 'stage.renamed']);
    }

    public function test_an_owner_can_reorder_an_areas_stages(): void
    {
        $ids = Stage::query()->forArea(PracticeArea::Probate)->pluck('id')->all();

        $this->putJson('/api/stages/order', ['practice_area' => 'probate', 'stage_ids' => array_reverse($ids)])
            ->assertOk()
            ->assertJsonPath('data.*.name', ['Litigation', 'Accounting', 'Appointment', 'Intake']);
    }

    public function test_a_reorder_must_list_exactly_that_areas_stages(): void
    {
        $ids = Stage::query()->forArea(PracticeArea::Probate)->pluck('id')->all();
        $foreign = Stage::query()->forArea(PracticeArea::Guardianship)->value('id');

        $this->putJson('/api/stages/order', ['practice_area' => 'probate', 'stage_ids' => array_slice($ids, 1)])->assertUnprocessable();
        $this->putJson('/api/stages/order', ['practice_area' => 'probate', 'stage_ids' => [...array_slice($ids, 1), $foreign]])->assertUnprocessable();

        $this->assertSame(['Intake', 'Appointment', 'Accounting', 'Litigation'], $this->probateStages());
    }

    public function test_an_empty_stage_can_be_deleted_and_positions_close_up(): void
    {
        $this->deleteJson("/api/stages/{$this->stage('Appointment')->id}")->assertNoContent();

        $this->assertSame(['Intake', 'Accounting', 'Litigation'], $this->probateStages());
        $this->assertSame([1, 2, 3], Stage::query()->forArea(PracticeArea::Probate)->pluck('position')->all());
    }

    public function test_a_stage_holding_matters_or_the_last_stage_cannot_be_deleted(): void
    {
        Matter::factory()->for($this->owner->currentFirm)->create(['practice_area' => PracticeArea::Probate]);

        $this->deleteJson("/api/stages/{$this->stage('Intake')->id}")
            ->assertConflict()
            ->assertJsonPath('message', 'Move the matters in this stage (including closed ones) to another stage first.');

        $mentalHealth = Stage::query()->forArea(PracticeArea::MentalHealth)->get();
        $this->deleteJson("/api/stages/{$mentalHealth[0]->id}")->assertNoContent();
        $this->deleteJson("/api/stages/{$mentalHealth[1]->id}")->assertNoContent();
        $this->deleteJson("/api/stages/{$mentalHealth[2]->id}")
            ->assertConflict()
            ->assertJsonPath('message', 'Each practice area needs at least one stage.');
    }

    #[DataProvider('rolesThatCannotManage')]
    public function test_only_owners_can_change_stages(Role $role): void
    {
        $this->actingAs($this->member($role, $this->owner->currentFirm));
        $stage = $this->stage('Appointment');

        $this->postJson('/api/stages', ['practice_area' => 'probate', 'name' => 'New'])->assertForbidden();
        $this->putJson("/api/stages/{$stage->id}", ['name' => 'Renamed'])->assertForbidden();
        $this->deleteJson("/api/stages/{$stage->id}")->assertForbidden();
        $this->putJson('/api/stages/order', ['practice_area' => 'probate', 'stage_ids' => [$stage->id]])->assertForbidden();

        $this->assertSame(['Intake', 'Appointment', 'Accounting', 'Litigation'], $this->probateStages());
    }

    public static function rolesThatCannotManage(): array
    {
        return ['lawyer' => [Role::Lawyer], 'paralegal' => [Role::Paralegal]];
    }

    public function test_another_firms_stages_look_like_they_do_not_exist(): void
    {
        $theirs = Stage::withoutGlobalScopes()->where('firm_id', $this->member(Role::Owner)->current_firm_id)->first();

        $this->putJson("/api/stages/{$theirs->id}", ['name' => 'Hacked'])->assertNotFound();
        $this->deleteJson("/api/stages/{$theirs->id}")->assertNotFound();
    }
}
