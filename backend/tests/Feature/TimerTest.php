<?php

namespace Tests\Feature;

use App\Enums\PayerType;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Matter;
use App\Models\TimeEntry;
use App\Models\Timer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TimerTest extends TestCase
{
    use RefreshDatabase;

    private User $lawyer;

    private Matter $matter;

    protected function setUp(): void
    {
        parent::setUp();
        // Freeze the clock so travel() moves from a fixed instant: real time ticking between requests would add stray seconds.
        $this->travelTo('2026-11-04 14:00:00');
        $this->lawyer = $this->member(Role::Lawyer);
        $this->actingAs($this->lawyer);
        $this->matter = Matter::factory()->for($this->lawyer->currentFirm)->create(['payer_type' => PayerType::PrivateHourly]);
    }

    public function test_a_running_timer_becomes_a_rounded_time_entry_when_stopped(): void
    {
        $this->postJson('/api/timer', ['matter_id' => $this->matter->id, 'description' => 'Reviewing the hospital record'])
            ->assertCreated()
            ->assertJsonPath('data.matter.reference', $this->matter->reference)
            ->assertJsonPath('data.elapsed_seconds', 0);

        $this->travel(47)->minutes();
        // Still there after a refresh or on another device: the server knows when it started.
        $this->getJson('/api/timer')->assertJsonPath('data.elapsed_seconds', 47 * 60);

        $this->postJson('/api/timer/stop')
            ->assertCreated()
            ->assertJsonPath('data.minutes', 48)
            ->assertJsonPath('data.description', 'Reviewing the hospital record')
            ->assertJsonPath('data.worked_on', '2026-11-04')
            ->assertJsonPath('data.billable', true);

        $this->assertDatabaseCount('timers', 0);
        $this->getJson('/api/timer')->assertJsonPath('data', null);
        $log = AuditLog::where('action', 'time_entry.created')->sole();
        $this->assertSame(['source' => 'timer', 'seconds' => 47 * 60], $log->metadata);
    }

    public function test_only_one_timer_runs_at_a_time(): void
    {
        $this->postJson('/api/timer', ['matter_id' => $this->matter->id])->assertCreated();

        $this->postJson('/api/timer', ['matter_id' => $this->matter->id])
            ->assertConflict()
            ->assertJsonPath('message', "You already have a timer running on {$this->matter->reference} {$this->matter->title}. Stop it first.");
        $this->assertDatabaseCount('timers', 1);
    }

    public function test_stopping_twice_logs_the_time_once(): void
    {
        $this->postJson('/api/timer', ['matter_id' => $this->matter->id, 'description' => 'Call with Grace']);
        $this->travel(10)->minutes();

        $this->postJson('/api/timer/stop')->assertCreated();
        $this->postJson('/api/timer/stop')
            ->assertConflict()
            ->assertJsonPath('message', 'No timer is running. It may have been stopped on another device.');

        $this->assertSame(1, TimeEntry::count());
    }

    public function test_the_work_must_be_described_before_stopping(): void
    {
        $this->postJson('/api/timer', ['matter_id' => $this->matter->id]);

        $this->postJson('/api/timer/stop')->assertJsonValidationErrors(['description' => 'Describe the work. It appears on the client’s bill.']);
        $this->assertDatabaseCount('timers', 1);

        $this->postJson('/api/timer/stop', ['description' => 'Drafted the response'])->assertCreated()->assertJsonPath('data.minutes', 6);
    }

    public function test_a_timer_left_on_for_over_a_day_must_be_corrected_or_discarded(): void
    {
        $this->postJson('/api/timer', ['matter_id' => $this->matter->id, 'description' => 'Drafting']);
        $this->travel(25)->hours();

        $this->postJson('/api/timer/stop')
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This timer ran for more than 24 hours, so it was probably left on. Correct the time, then stop it again.');
        $this->assertDatabaseCount('time_entries', 0);

        // Correct it to the real 2 hours, then stop: no need to throw it away and retype it.
        $this->putJson('/api/timer', ['elapsed_seconds' => 2 * 3600])->assertOk();
        $this->postJson('/api/timer/stop')->assertCreated()->assertJsonPath('data.minutes', 120);

        // Discarding still works too.
        $this->postJson('/api/timer', ['matter_id' => $this->matter->id]);
        $this->deleteJson('/api/timer')->assertNoContent();
        $this->assertDatabaseCount('timers', 0);
        $this->assertDatabaseCount('time_entries', 1);
    }

    public function test_the_description_is_saved_while_the_timer_runs(): void
    {
        $this->postJson('/api/timer', ['matter_id' => $this->matter->id]);
        $this->putJson('/api/timer', ['description' => 'Reviewing the will'])->assertOk()->assertJsonPath('data.description', 'Reviewing the will');
        $this->travel(10)->minutes();

        // Typed in the panel earlier, so stopping needs nothing more.
        $this->postJson('/api/timer/stop')->assertCreated()->assertJsonPath('data.description', 'Reviewing the will');
    }

    public function test_a_paused_timer_stops_counting_until_resumed(): void
    {
        $this->postJson('/api/timer', ['matter_id' => $this->matter->id, 'description' => 'Drafting the petition']);
        $this->travel(10)->minutes();

        $this->putJson('/api/timer', ['paused' => true])->assertOk()->assertJsonPath('data.paused', true)->assertJsonPath('data.elapsed_seconds', 600);
        $this->travel(30)->minutes(); // a call about another case
        $this->getJson('/api/timer')->assertJsonPath('data.elapsed_seconds', 600);

        $this->putJson('/api/timer', ['paused' => false])->assertOk()->assertJsonPath('data.paused', false);
        $this->travel(8)->minutes();

        $this->postJson('/api/timer/stop')->assertCreated()->assertJsonPath('data.minutes', 18);
    }

    public function test_the_time_so_far_can_be_corrected(): void
    {
        $this->postJson('/api/timer', ['matter_id' => $this->matter->id, 'description' => 'Call with the court clerk']);
        $this->travel(5)->minutes();

        // "I forgot to start it: it's been 45 minutes."
        $this->putJson('/api/timer', ['elapsed_seconds' => 45 * 60])->assertOk()->assertJsonPath('data.elapsed_seconds', 45 * 60);
        $this->travel(3)->minutes();

        $this->postJson('/api/timer/stop')->assertCreated()->assertJsonPath('data.minutes', 48);
        $this->putJson('/api/timer', ['elapsed_seconds' => 60])->assertNotFound();
    }

    public function test_a_correction_reaching_into_yesterday_dates_the_work_yesterday(): void
    {
        $this->travelTo('2026-11-05 05:30:00'); // 12:30 AM on the 5th in Boston
        $this->postJson('/api/timer', ['matter_id' => $this->matter->id, 'description' => 'Late-night filing']);
        $this->putJson('/api/timer', ['elapsed_seconds' => 3600]); // started at 11:30 PM on the 4th

        $this->postJson('/api/timer/stop')->assertJsonPath('data.worked_on', '2026-11-04');
    }

    public function test_corrections_are_limited_to_a_day(): void
    {
        $this->postJson('/api/timer', ['matter_id' => $this->matter->id]);

        $this->putJson('/api/timer', ['elapsed_seconds' => 24 * 3600 + 1])->assertJsonValidationErrors('elapsed_seconds');
        $this->putJson('/api/timer', ['elapsed_seconds' => -5])->assertJsonValidationErrors('elapsed_seconds');
    }

    public function test_the_timer_tells_the_browser_how_the_firm_rounds(): void
    {
        $this->lawyer->currentFirm->forceFill(['time_rounding' => 'nearest'])->save();

        $this->postJson('/api/timer', ['matter_id' => $this->matter->id])
            ->assertJsonPath('data.rounding', 'nearest')
            ->assertJsonPath('data.paused', false)
            ->assertJsonPath('data.matter.payer_type', 'private_hourly');
    }

    public function test_the_entry_is_dated_by_the_day_in_boston_not_utc(): void
    {
        $this->travelTo('2026-11-05 01:30:00'); // 8:30 PM on the 4th in Boston
        $this->postJson('/api/timer', ['matter_id' => $this->matter->id, 'description' => 'Evening prep']);
        $this->travel(30)->minutes();

        $this->postJson('/api/timer/stop')->assertJsonPath('data.worked_on', '2026-11-04');
    }

    public function test_the_firms_rounding_rule_applies(): void
    {
        $this->lawyer->currentFirm->forceFill(['time_rounding' => 'nearest'])->save();
        $this->postJson('/api/timer', ['matter_id' => $this->matter->id, 'description' => 'Call']);
        $this->travel(8)->minutes();

        $this->postJson('/api/timer/stop')->assertJsonPath('data.minutes', 6);
    }

    public function test_each_person_sees_only_their_own_timer(): void
    {
        $this->postJson('/api/timer', ['matter_id' => $this->matter->id]);
        $colleague = $this->member(Role::Paralegal, $this->lawyer->currentFirm);

        $this->actingAs($colleague)->getJson('/api/timer')->assertJsonPath('data', null);
        $this->postJson('/api/timer', ['matter_id' => $this->matter->id])->assertCreated();
        $this->assertSame(2, Timer::count());
    }

    public function test_a_timer_cant_be_started_on_another_firms_matter(): void
    {
        $theirs = Matter::factory()->for($this->member(Role::Owner)->currentFirm)->create();

        $this->postJson('/api/timer', ['matter_id' => $theirs->id])->assertJsonValidationErrors(['matter_id' => 'Choose one of your firm’s matters.']);
    }
}
