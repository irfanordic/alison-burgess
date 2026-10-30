<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Matter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventTest extends TestCase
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

    private function hearing(Matter $matter, array $attributes = []): Event
    {
        $event = new Event($attributes + ['kind' => 'hearing', 'title' => 'Commitment hearing', 'date' => '2026-11-04', 'starts_at' => '09:00']);
        $event->matter_id = $matter->id;
        $event->firm_id = $matter->firm_id;
        $event->save();

        return $event;
    }

    public function test_anyone_in_the_firm_can_schedule_a_hearing(): void
    {
        $matter = $this->matter();

        $this->postJson("/api/matters/{$matter->id}/events", [
            'kind' => 'hearing',
            'title' => 'Commitment hearing',
            'date' => '2026-11-04',
            'starts_at' => '09:00',
            'ends_at' => '10:30',
            'location' => 'Harborview Behavioral Hospital, hearing room 2',
        ])
            ->assertCreated()
            ->assertJsonPath('data.kind_label', 'Hearing')
            ->assertJsonPath('data.date', '2026-11-04')
            ->assertJsonPath('data.starts_at', '09:00')
            ->assertJsonPath('data.ends_at', '10:30');

        $this->assertDatabaseHas('audit_logs', ['action' => 'event.created', 'user_id' => $this->paralegal->id]);
    }

    public function test_the_time_is_stored_exactly_as_entered(): void
    {
        // A wall-clock time, not a UTC instant: 9:00 stays 9:00, even across the
        // daylight-saving change (Nov 1, 2026) and whatever the server's time zone.
        $matter = $this->matter();
        $this->postJson("/api/matters/{$matter->id}/events", ['kind' => 'hearing', 'title' => 'Before DST ends', 'date' => '2026-10-30', 'starts_at' => '09:00']);
        $this->postJson("/api/matters/{$matter->id}/events", ['kind' => 'hearing', 'title' => 'After DST ends', 'date' => '2026-11-02', 'starts_at' => '09:00']);

        $this->getJson("/api/matters/{$matter->id}/events")
            ->assertJsonStructure(['today'])
            ->assertJsonPath('data.*.starts_at', ['09:00', '09:00'])
            ->assertJsonPath('data.*.date', ['2026-10-30', '2026-11-02']);
    }

    public function test_times_must_make_sense(): void
    {
        $matter = $this->matter();
        $url = "/api/matters/{$matter->id}/events";
        $base = ['kind' => 'meeting', 'title' => 'Client meeting', 'date' => '2026-11-04'];

        $this->postJson($url, $base + ['starts_at' => '10:00', 'ends_at' => '09:30'])->assertJsonValidationErrors('ends_at');
        $this->postJson($url, $base + ['ends_at' => '09:30'])->assertJsonValidationErrors('ends_at'); // end without a start
        $this->postJson($url, $base + ['starts_at' => '9am'])->assertJsonValidationErrors('starts_at');
        $this->postJson($url, ['kind' => 'party', 'date' => '04/11/2026'])->assertJsonValidationErrors(['kind', 'title', 'date']);
        $this->postJson($url, $base)->assertCreated(); // all day: no times at all is fine
    }

    public function test_moving_a_hearing_records_before_and_after(): void
    {
        $event = $this->hearing($this->matter());

        $this->putJson("/api/events/{$event->id}", ['date' => '2026-11-05', 'starts_at' => '14:00'])
            ->assertOk()
            ->assertJsonPath('data.date', '2026-11-05')
            ->assertJsonPath('data.starts_at', '14:00');

        $log = AuditLog::where('action', 'event.updated')->sole();
        $this->assertSame('2026-11-04', $log->before['date']);
        $this->assertSame('2026-11-05', $log->after['date']);
    }

    public function test_an_end_time_is_checked_against_the_saved_start_time(): void
    {
        $event = $this->hearing($this->matter()); // starts 09:00

        $this->putJson("/api/events/{$event->id}", ['ends_at' => '08:00'])->assertJsonValidationErrors('ends_at');
    }

    public function test_cancelling_keeps_the_event_as_history(): void
    {
        $event = $this->hearing($this->matter());

        $this->postJson("/api/events/{$event->id}/cancel")->assertOk()->assertJsonPath('data.cancelled', true);
        $this->putJson("/api/events/{$event->id}", ['title' => 'Back on'])->assertConflict();

        $this->assertNotNull($event->fresh()->cancelled_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'event.cancelled', 'subject_id' => $event->id]);
    }

    public function test_a_closed_matter_cannot_get_events(): void
    {
        $matter = $this->matter();
        $matter->forceFill(['status' => Matter::STATUS_CLOSED])->save();

        $this->postJson("/api/matters/{$matter->id}/events", ['kind' => 'meeting', 'title' => 'Too late', 'date' => '2026-11-04'])->assertConflict();
    }

    public function test_another_firms_events_are_not_found(): void
    {
        $theirMatter = $this->matter($this->member(Role::Owner));
        $theirs = $this->hearing($theirMatter);

        $this->getJson("/api/matters/{$theirMatter->id}/events")->assertNotFound();
        $this->putJson("/api/events/{$theirs->id}", ['title' => 'Sneaky'])->assertNotFound();
        $this->postJson("/api/events/{$theirs->id}/cancel")->assertNotFound();
    }
}
