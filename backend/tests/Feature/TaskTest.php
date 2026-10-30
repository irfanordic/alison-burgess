<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Matter;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase;

    private User $paralegal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->paralegal = $this->member(Role::Paralegal);
        $this->actingAs($this->paralegal);
    }

    private function matter(?User $user = null): Matter
    {
        return Matter::factory()->for(($user ?? $this->paralegal)->currentFirm)->create();
    }

    private function task(Matter $matter, array $attributes = []): Task
    {
        $task = new Task($attributes + ['title' => 'Call Dr. Patel']);
        $task->matter_id = $matter->id;
        $task->firm_id = $matter->firm_id;
        $task->save();

        return $task;
    }

    public function test_anyone_in_the_firm_can_add_a_task_and_assign_it(): void
    {
        $matter = $this->matter();
        $lawyer = $this->member(Role::Lawyer, $this->paralegal->currentFirm);

        $this->postJson("/api/matters/{$matter->id}/tasks", [
            'title' => 'Request the medical certificate',
            'due_on' => '2026-11-12',
            'assigned_to' => $lawyer->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Request the medical certificate')
            ->assertJsonPath('data.due_on', '2026-11-12')
            ->assertJsonPath('data.assignee.name', $lawyer->name)
            ->assertJsonPath('data.done', false);

        $task = Task::sole();
        $this->assertSame($this->paralegal->id, $task->created_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'task.created', 'subject_id' => $task->id, 'user_id' => $this->paralegal->id]);
    }

    public function test_a_task_can_only_be_assigned_to_someone_in_the_firm(): void
    {
        $matter = $this->matter();
        $outsider = $this->member(Role::Lawyer);

        $this->postJson("/api/matters/{$matter->id}/tasks", ['title' => 'Draft', 'assigned_to' => $outsider->id])
            ->assertJsonValidationErrors('assigned_to');
    }

    public function test_ticking_off_and_reopening_a_task(): void
    {
        $task = $this->task($this->matter());

        $this->putJson("/api/tasks/{$task->id}", ['done' => true])
            ->assertOk()
            ->assertJsonPath('data.done', true)
            ->assertJsonPath('data.completed_by', $this->paralegal->name);
        $this->assertSame('task.completed', AuditLog::latest('id')->first()->action);

        $this->putJson("/api/tasks/{$task->id}", ['done' => false])
            ->assertOk()
            ->assertJsonPath('data.done', false)
            ->assertJsonPath('data.completed_at', null);
        $this->assertSame('task.reopened', AuditLog::latest('id')->first()->action);
    }

    public function test_editing_a_task_records_before_and_after(): void
    {
        $task = $this->task($this->matter(), ['due_on' => '2026-11-12']);

        $this->putJson("/api/tasks/{$task->id}", ['title' => 'Call Dr. Patel again', 'due_on' => '2026-11-13'])->assertOk();

        $log = AuditLog::where('action', 'task.updated')->sole();
        $this->assertSame(['title' => 'Call Dr. Patel', 'due_on' => '2026-11-12'], $log->before);
        $this->assertSame(['title' => 'Call Dr. Patel again', 'due_on' => '2026-11-13'], $log->after);
    }

    public function test_the_list_shows_open_tasks_soonest_first_then_done_ones(): void
    {
        $matter = $this->matter();
        $this->task($matter, ['title' => 'No date']);
        $this->task($matter, ['title' => 'Later', 'due_on' => '2026-12-01']);
        $this->task($matter, ['title' => 'Sooner', 'due_on' => '2026-11-05']);
        $this->task($matter, ['title' => 'Done'])->forceFill(['completed_at' => now()])->save();

        $this->getJson("/api/matters/{$matter->id}/tasks")
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Sooner', 'Later', 'No date', 'Done']);
    }

    public function test_a_closed_matter_cannot_get_or_change_tasks(): void
    {
        $matter = $this->matter();
        $task = $this->task($matter);
        $matter->forceFill(['status' => Matter::STATUS_CLOSED])->save();

        $this->postJson("/api/matters/{$matter->id}/tasks", ['title' => 'Too late'])->assertConflict();
        $this->putJson("/api/tasks/{$task->id}", ['done' => true])->assertConflict();
    }

    public function test_input_is_validated(): void
    {
        $matter = $this->matter();

        $this->postJson("/api/matters/{$matter->id}/tasks", ['due_on' => '12/11/2026'])
            ->assertJsonValidationErrors(['title', 'due_on']);
    }

    public function test_another_firms_tasks_are_not_found(): void
    {
        $theirMatter = $this->matter($this->member(Role::Owner));
        $theirTask = $this->task($theirMatter);

        $this->getJson("/api/matters/{$theirMatter->id}/tasks")->assertNotFound();
        $this->postJson("/api/matters/{$theirMatter->id}/tasks", ['title' => 'Sneaky'])->assertNotFound();
        $this->putJson("/api/tasks/{$theirTask->id}", ['done' => true])->assertNotFound();
    }
}
