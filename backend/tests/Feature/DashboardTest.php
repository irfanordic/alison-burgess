<?php

namespace Tests\Feature;

use App\Actions\ApplyDeadlineRules;
use App\Enums\PracticeArea;
use App\Enums\Role;
use App\Enums\TriggerDate;
use App\Models\Matter;
use App\Models\MatterKeyDate;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $lawyer;

    protected function setUp(): void
    {
        parent::setUp();
        // Thursday Nov 5, 2026, mid-afternoon in Boston.
        Carbon::setTestNow(Carbon::parse('2026-11-05 15:00', 'America/New_York'));
        $this->lawyer = $this->member(Role::Lawyer);
        $this->actingAs($this->lawyer);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function matter(PracticeArea $area = PracticeArea::EstatePlanning, string $title = 'A matter', ?User $user = null): Matter
    {
        return Matter::factory()->for(($user ?? $this->lawyer)->currentFirm)->create(['practice_area' => $area, 'title' => $title]);
    }

    private function task(Matter $matter, string $title, ?string $dueOn, array $attributes = []): Task
    {
        $task = new Task(['title' => $title, 'due_on' => $dueOn]);
        $task->matter_id = $matter->id;
        $task->firm_id = $matter->firm_id;
        $task->forceFill($attributes)->save();

        return $task;
    }

    private function keyDate(Matter $matter, TriggerDate $trigger, string $date): void
    {
        MatterKeyDate::create(['firm_id' => $matter->firm_id, 'matter_id' => $matter->id, 'key' => $trigger, 'date' => $date]);
        app(ApplyDeadlineRules::class)->keyDateChanged($matter, $trigger, $this->lawyer);
    }

    public function test_items_land_in_overdue_today_and_the_next_seven_days(): void
    {
        $matter = $this->matter();
        $this->task($matter, 'Yesterday', '2026-11-04');
        $this->task($matter, 'Today', '2026-11-05');
        $this->task($matter, 'In a week', '2026-11-12');
        $this->task($matter, 'Too far', '2026-11-13');
        $this->task($matter, 'No date', null);
        $this->task($matter, 'Done already', '2026-11-04', ['completed_at' => now()]);

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('today', '2026-11-05')
            ->assertJsonPath('overdue.*.title', ['Yesterday'])
            ->assertJsonPath('overdue.0.days_until', -1)
            ->assertJsonPath('today_items.*.title', ['Today'])
            ->assertJsonPath('upcoming.*.title', ['In a week'])
            ->assertJsonPath('upcoming.0.matter.title', 'A matter');
    }

    public function test_deadlines_and_tasks_appear_together_deadlines_first_on_the_same_day(): void
    {
        $probate = $this->matter(PracticeArea::Probate, 'Estate of Chen');
        $this->keyDate($probate, TriggerDate::ReturnDate, '2026-10-09'); // + 30 calendar days = Sun Nov 8 → Mon Nov 9
        $this->task($probate, 'Prepare affidavit', '2026-11-09');

        $this->getJson('/api/dashboard')
            ->assertJsonPath('upcoming.*.type', ['deadline', 'task'])
            ->assertJsonPath('upcoming.0.title', 'Affidavit of objections due')
            ->assertJsonPath('upcoming.0.status', 'unconfirmed')
            ->assertJsonPath('upcoming.0.due_on', '2026-11-09');
    }

    public function test_commitment_deadlines_are_always_pinned_even_without_a_date(): void
    {
        $waiting = $this->matter(PracticeArea::MentalHealth, 'No petition date yet');
        $later = $this->matter(PracticeArea::MentalHealth, 'Recommitment far away');
        $this->keyDate($later, TriggerDate::RecommitmentPetitionFiled, '2026-11-04'); // due Nov 18, beyond 7 days

        $response = $this->getJson('/api/dashboard')->assertOk();

        $response->assertJsonPath('pinned.*.matter.title', ['No petition date yet', 'Recommitment far away', 'Recommitment far away']);
        $response->assertJsonPath('pinned.0.status', 'needs_date');
        $response->assertJsonPath('pinned.0.days_until', null);
        $this->assertSame([], $response->json('upcoming'));
        $this->assertSame($waiting->id, $response->json('pinned.0.matter.id'));
    }

    public function test_closed_matters_and_other_firms_stay_off(): void
    {
        $closed = $this->matter(title: 'Closed');
        $this->task($closed, 'Old task', '2026-11-04');
        $closed->forceFill(['status' => Matter::STATUS_CLOSED])->save();
        $this->matter(PracticeArea::MentalHealth, 'Theirs', $this->member(Role::Owner));
        $theirMatter = $this->matter(title: 'Theirs too', user: $this->member(Role::Owner));
        $this->task($theirMatter, 'Their task', '2026-11-05');

        $this->getJson('/api/dashboard')
            ->assertJsonPath('pinned', [])
            ->assertJsonPath('overdue', [])
            ->assertJsonPath('today_items', [])
            ->assertJsonPath('upcoming', []);
    }

    public function test_today_is_the_firms_day_not_the_servers(): void
    {
        // 11:30 PM Thursday in Boston is already Friday in UTC.
        Carbon::setTestNow(Carbon::parse('2026-11-05 23:30', 'America/New_York'));
        $this->task($this->matter(), 'Due Thursday', '2026-11-05');

        $this->getJson('/api/dashboard')
            ->assertJsonPath('today', '2026-11-05')
            ->assertJsonPath('today_items.*.title', ['Due Thursday']);
    }
}
