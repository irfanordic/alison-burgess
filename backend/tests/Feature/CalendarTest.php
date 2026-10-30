<?php

namespace Tests\Feature;

use App\Actions\ApplyDeadlineRules;
use App\Enums\PracticeArea;
use App\Enums\Role;
use App\Enums\TriggerDate;
use App\Models\Event;
use App\Models\Matter;
use App\Models\MatterKeyDate;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CalendarTest extends TestCase
{
    use RefreshDatabase;

    private User $lawyer;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-05 15:00', 'America/New_York'));
        $this->lawyer = $this->member(Role::Lawyer);
        $this->actingAs($this->lawyer);
    }

    private function matter(PracticeArea $area = PracticeArea::Probate, ?User $user = null): Matter
    {
        return Matter::factory()->for(($user ?? $this->lawyer)->currentFirm)->create(['practice_area' => $area, 'title' => 'Estate of Chen']);
    }

    private function event(Matter $matter, string $date, ?string $time, string $title, array $attributes = []): Event
    {
        $event = new Event(['kind' => 'hearing', 'title' => $title, 'date' => $date, 'starts_at' => $time]);
        $event->matter_id = $matter->id;
        $event->firm_id = $matter->firm_id;
        $event->forceFill($attributes)->save();

        return $event;
    }

    private function task(Matter $matter, string $dueOn, string $title, array $attributes = []): Task
    {
        $task = new Task(['title' => $title, 'due_on' => $dueOn]);
        $task->matter_id = $matter->id;
        $task->firm_id = $matter->firm_id;
        $task->forceFill($attributes)->save();

        return $task;
    }

    public function test_deadlines_hearings_and_tasks_in_one_sorted_list(): void
    {
        $matter = $this->matter();
        MatterKeyDate::create(['firm_id' => $matter->firm_id, 'matter_id' => $matter->id, 'key' => TriggerDate::ReturnDate, 'date' => '2026-10-09']);
        app(ApplyDeadlineRules::class)->keyDateChanged($matter, TriggerDate::ReturnDate, $this->lawyer); // due Mon Nov 9
        $this->event($matter, '2026-11-09', '14:00', 'Afternoon hearing');
        $this->event($matter, '2026-11-09', '09:30', 'Morning meeting', ['kind' => 'meeting', 'location' => 'Office']);
        $this->task($matter, '2026-11-09', 'File affidavit');
        $this->task($matter, '2026-11-02', 'Earlier task');

        $this->getJson('/api/calendar?from=2026-11-01&to=2026-11-30')
            ->assertOk()
            ->assertJsonPath('today', '2026-11-05')
            ->assertJsonPath('items.*.title', ['Earlier task', 'Affidavit of objections due', 'File affidavit', 'Morning meeting', 'Afternoon hearing'])
            ->assertJsonPath('items.3.kind', 'meeting')
            ->assertJsonPath('items.3.starts_at', '09:30')
            ->assertJsonPath('items.3.location', 'Office')
            ->assertJsonPath('items.1.status', 'unconfirmed')
            ->assertJsonPath('items.1.matter.title', 'Estate of Chen');
    }

    public function test_only_the_asked_range_and_only_live_items(): void
    {
        $matter = $this->matter();
        $this->event($matter, '2026-10-31', null, 'Before the range');
        $this->event($matter, '2026-12-01', null, 'After the range');
        $this->event($matter, '2026-11-10', null, 'Cancelled', ['cancelled_at' => now()]);
        $this->task($matter, '2026-11-10', 'Done task', ['completed_at' => now()]);
        $closed = $this->matter();
        $this->event($closed, '2026-11-10', null, 'On a closed matter');
        $closed->forceFill(['status' => Matter::STATUS_CLOSED])->save();
        $this->event($this->matter(user: $this->member(Role::Owner)), '2026-11-10', null, 'Another firm');
        $this->event($matter, '2026-11-30', null, 'Last day counts');

        $this->getJson('/api/calendar?from=2026-11-01&to=2026-11-30')
            ->assertJsonPath('items.*.title', ['Last day counts']);
    }

    public function test_the_range_is_validated_and_bounded(): void
    {
        $this->getJson('/api/calendar')->assertJsonValidationErrors(['from', 'to']);
        $this->getJson('/api/calendar?from=2026-11-30&to=2026-11-01')->assertJsonValidationErrors('to');
        $this->getJson('/api/calendar?from=2026-01-01&to=2026-12-31')->assertUnprocessable();
        $this->getJson('/api/calendar?from=2026-10-25&to=2026-12-05')->assertOk(); // a 6-week month grid
    }

    public function test_hearings_show_on_the_dashboard_from_today_on(): void
    {
        $matter = $this->matter();
        $this->event($matter, '2026-11-04', '09:00', 'Yesterday’s hearing');
        $this->event($matter, '2026-11-05', '14:00', 'Today’s hearing', ['location' => 'Norfolk Probate Court']);
        $this->event($matter, '2026-11-05', '09:00', 'This morning');
        $this->event($matter, '2026-11-06', null, 'Cancelled', ['cancelled_at' => now()]);

        $this->getJson('/api/dashboard')
            ->assertJsonPath('overdue', []) // a past hearing isn't "overdue"
            ->assertJsonPath('today_items.*.title', ['This morning', 'Today’s hearing'])
            ->assertJsonPath('today_items.1.type', 'event')
            ->assertJsonPath('today_items.1.starts_at', '14:00')
            ->assertJsonPath('today_items.1.location', 'Norfolk Probate Court')
            ->assertJsonPath('upcoming', []);
    }
}
