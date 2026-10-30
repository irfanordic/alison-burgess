<?php

namespace Tests\Feature;

use App\Models\Deadline;
use App\Models\Event;
use App\Models\Matter;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The demo data is how people first see the app; if the seeder breaks, nobody notices until a demo. */
class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_data_seeds_cleanly(): void
    {
        $this->seed();

        $this->assertSame(5, Matter::withoutGlobalScopes()->count());
        $this->assertGreaterThan(0, Deadline::withoutGlobalScopes()->count());
        $this->assertGreaterThan(0, Task::withoutGlobalScopes()->count());
        $hearing = Event::withoutGlobalScopes()->where('title', 'Commitment hearing')->sole();
        // The demo hearing sits on the computed hearing deadline.
        $this->assertSame(
            Deadline::withoutGlobalScopes()->where('matter_id', $hearing->matter_id)->value('due_on')->format('Y-m-d'),
            $hearing->date->format('Y-m-d'),
        );
    }
}
