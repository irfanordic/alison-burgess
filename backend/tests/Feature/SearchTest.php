<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Contact;
use App\Models\Document;
use App\Models\Matter;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use RefreshDatabase;

    private User $lawyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lawyer = $this->member(Role::Lawyer);
        $this->actingAs($this->lawyer);
    }

    private function matter(array $attributes = [], ?User $user = null): Matter
    {
        return Matter::factory()->for(($user ?? $this->lawyer)->currentFirm)->create($attributes);
    }

    private function document(Matter $matter, string $name): Document
    {
        return Document::forceCreate(['firm_id' => $matter->firm_id, 'matter_id' => $matter->id, 'name' => $name]);
    }

    private function task(Matter $matter, string $title, array $attributes = []): Task
    {
        return Task::forceCreate(['firm_id' => $matter->firm_id, 'matter_id' => $matter->id, 'title' => $title, ...$attributes]);
    }

    public function test_one_search_finds_contacts_matters_documents_and_tasks(): void
    {
        Contact::factory()->for($this->lawyer->currentFirm)->create(['type' => 'person', 'first_name' => 'Maria', 'last_name' => 'Rivera']);
        $matter = $this->matter(['title' => 'Estate of Elena Rivera']);
        $this->document($matter, 'Rivera will (signed)');
        $this->task($matter, 'Call the Rivera family about the hearing');
        $this->task($matter, 'Unrelated task');

        $response = $this->getJson('/api/search?q=rivera')->assertOk();

        $this->assertSame(['Maria Rivera'], $response->json('contacts.*.name'));
        $this->assertSame(['Estate of Elena Rivera'], $response->json('matters.*.title'));
        $this->assertSame(['Rivera will (signed)'], $response->json('documents.*.name'));
        $this->assertSame($matter->id, $response->json('documents.0.matter.id'));
        $this->assertSame(['Call the Rivera family about the hearing'], $response->json('tasks.*.title'));
    }

    public function test_matters_are_found_by_docket_number_and_reference(): void
    {
        $matter = $this->matter(['title' => 'Guardianship of J. Doe', 'docket_number' => 'MI24P1234GD']);

        $this->getJson('/api/search?q=p1234')->assertOk()->assertJsonPath('matters.0.id', $matter->id);
        $this->getJson('/api/search?q='.$matter->fresh()->reference)->assertOk()->assertJsonPath('matters.0.id', $matter->id);
    }

    public function test_another_firms_records_never_appear(): void
    {
        $outsider = $this->member(Role::Owner);
        $theirs = $this->matter(['title' => 'Estate of Rivera (other firm)'], $outsider);
        $this->document($theirs, 'Rivera secret memo');
        $this->task($theirs, 'Rivera secret task');
        Contact::factory()->for($outsider->currentFirm)->create(['type' => 'person', 'first_name' => 'Rosa', 'last_name' => 'Rivera']);

        $this->getJson('/api/search?q=rivera')
            ->assertOk()
            ->assertJsonCount(0, 'contacts')
            ->assertJsonCount(0, 'matters')
            ->assertJsonCount(0, 'documents')
            ->assertJsonCount(0, 'tasks');
    }

    public function test_archived_contacts_and_documents_are_left_out_but_closed_matters_are_kept(): void
    {
        Contact::factory()->for($this->lawyer->currentFirm)->create(['type' => 'person', 'first_name' => 'Old', 'last_name' => 'Rivera', 'archived_at' => now()]);
        $closed = $this->matter(['title' => 'Rivera estate plan 2019', 'status' => Matter::STATUS_CLOSED]);
        $open = $this->matter(['title' => 'Rivera probate']);
        $this->document($open, 'Rivera old draft')->forceFill(['archived_at' => now()])->save();

        $response = $this->getJson('/api/search?q=rivera')->assertOk();

        $this->assertSame([], $response->json('contacts'));
        $this->assertSame([], $response->json('documents'));
        $this->assertSame([$open->id, $closed->id], $response->json('matters.*.id')); // open first
    }

    public function test_open_tasks_come_before_finished_ones(): void
    {
        $matter = $this->matter();
        $this->task($matter, 'File inventory (done)', ['completed_at' => now()]);
        $this->task($matter, 'File inventory', ['due_on' => '2026-12-01']);

        $this->getJson('/api/search?q=inventory')
            ->assertOk()
            ->assertJsonPath('tasks.0.title', 'File inventory')
            ->assertJsonPath('tasks.0.done', false)
            ->assertJsonPath('tasks.0.due_on', '2026-12-01')
            ->assertJsonPath('tasks.1.done', true);
    }

    public function test_each_group_is_capped(): void
    {
        $matter = $this->matter(['title' => 'Unrelated']);
        foreach (range(1, 8) as $i) {
            $this->task($matter, "Rivera follow-up {$i}");
        }

        $this->getJson('/api/search?q=rivera')->assertOk()->assertJsonCount(5, 'tasks');
    }

    public function test_wildcards_in_the_search_are_treated_as_plain_text(): void
    {
        $this->matter(['title' => 'Estate of Chen']);

        $this->getJson('/api/search?q=%25%25')->assertOk()->assertJsonCount(0, 'matters');
    }

    public function test_a_search_needs_at_least_two_characters_and_a_login(): void
    {
        $this->getJson('/api/search?q=r')->assertUnprocessable()->assertJsonValidationErrors('q');

        auth()->forgetGuards();
        $this->app['auth']->guard('web')->logout();
        $this->getJson('/api/search?q=rivera')->assertUnauthorized();
    }
}
