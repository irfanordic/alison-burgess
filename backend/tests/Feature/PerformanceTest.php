<?php

namespace Tests\Feature;

use App\Enums\PracticeArea;
use App\Enums\Role;
use App\Http\Controllers\DashboardController;
use App\Models\Contact;
use App\Models\Matter;
use App\Models\Task;
use App\Models\User;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Database\Seeders\LoadTestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Guards for the M7 performance work (lesson 24). The PRD's target is a firm
 * with 2,000 matters; these check the *shape* that keeps pages fast at that size:
 * a fixed number of queries however much data there is, and capped lists.
 */
class PerformanceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->member(Role::Owner);
        $this->actingAs($this->owner);
    }

    /** A matter with a client, a couple of tasks due soon (one overdue), and a hearing. */
    private function busyMatter(PracticeArea $area = PracticeArea::Probate): Matter
    {
        $matter = Matter::factory()->for($this->owner->currentFirm)->create(['practice_area' => $area, 'responsible_user_id' => $this->owner->id]);
        $client = Contact::factory()->for($this->owner->currentFirm)->create();
        $matter->participants()->forceCreate(['firm_id' => $matter->firm_id, 'contact_id' => $client->id, 'role' => 'client']);
        $today = CarbonImmutable::parse(BusinessDate::today());
        foreach ([-2, 3] as $days) {
            Task::forceCreate(['firm_id' => $matter->firm_id, 'matter_id' => $matter->id, 'title' => 'Call the client', 'due_on' => $today->addDays($days)->toDateString(), 'assigned_to' => $this->owner->id]);
        }
        $matter->events()->forceCreate(['firm_id' => $matter->firm_id, 'kind' => 'hearing', 'title' => 'Hearing', 'date' => $today->addDay()->toDateString()]);

        return $matter;
    }

    private function queriesFor(string $path): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson($path)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    /**
     * "N+1": one query for the list, then one more for *each* row's related data.
     * Fine with 3 matters, slow with 2,000. If any of these pages ever starts
     * doing that, its query count grows between the two measurements and this fails.
     */
    public function test_busy_pages_use_the_same_number_of_queries_however_many_matters_there_are(): void
    {
        $first = $this->busyMatter();
        $this->busyMatter(PracticeArea::MentalHealth);
        $paths = ['/api/dashboard', '/api/matters', '/api/pipelines/probate', '/api/search?q=client', '/api/contacts', "/api/matters/{$first->id}", "/api/matters/{$first->id}/tasks"];
        array_map($this->queriesFor(...), $paths); // warm-up: the first request also fills a few in-memory lookups
        $before = array_map($this->queriesFor(...), $paths);

        foreach (range(1, 8) as $i) {
            $this->busyMatter($i % 2 ? PracticeArea::Probate : PracticeArea::MentalHealth);
        }
        $after = array_map($this->queriesFor(...), $paths);

        $this->assertSame(array_combine($paths, $before), array_combine($paths, $after));
    }

    public function test_long_dashboard_sections_are_cut_at_the_limit_but_still_counted(): void
    {
        $matter = $this->busyMatter(); // 1 overdue task
        $yesterday = CarbonImmutable::parse(BusinessDate::today())->subDay()->toDateString();
        foreach (range(1, DashboardController::SECTION_LIMIT + 4) as $i) {
            Task::forceCreate(['firm_id' => $matter->firm_id, 'matter_id' => $matter->id, 'title' => "Overdue {$i}", 'due_on' => $yesterday]);
        }
        $total = DashboardController::SECTION_LIMIT + 5;

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('counts.overdue', $total)
            ->assertJsonPath('limit', DashboardController::SECTION_LIMIT)
            ->assertJsonCount(DashboardController::SECTION_LIMIT, 'overdue')
            ->assertJsonPath('counts.upcoming', 2); // the task in 3 days + tomorrow's hearing

        $this->getJson('/api/dashboard?all=overdue')->assertOk()->assertJsonCount($total, 'overdue');
        $this->getJson('/api/dashboard?all=everything')->assertUnprocessable();
    }

    public function test_the_load_test_firm_can_be_generated(): void
    {
        $this->artisan('perf:seed', ['--matters' => 8])->assertSuccessful();

        $owner = User::where('email', LoadTestSeeder::OWNER_EMAIL)->sole();
        $this->assertSame(8, Matter::withoutGlobalScopes()->where('firm_id', $owner->current_firm_id)->count());
        $this->assertGreaterThan(0, Task::withoutGlobalScopes()->where('firm_id', $owner->current_firm_id)->count());

        $this->actingAs($owner)->getJson('/api/dashboard')->assertOk();
    }

    public function test_the_load_test_firm_is_never_created_on_a_server(): void
    {
        $this->app['env'] = 'staging';

        $this->artisan('perf:seed', ['--matters' => 2])->assertFailed();
        $this->assertDatabaseMissing('users', ['email' => LoadTestSeeder::OWNER_EMAIL]);
    }
}
