<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ConflictCheck;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ConflictCheckTest extends TestCase
{
    use RefreshDatabase;

    private User $lawyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lawyer = $this->member(Role::Lawyer);
        $this->actingAs($this->lawyer);
    }

    private function contact(array $attributes, ?User $owner = null): Contact
    {
        return Contact::factory()->for(($owner ?? $this->lawyer)->currentFirm)->create($attributes);
    }

    /** @return array<string, mixed> hits for the first party */
    private function search(string $name, ?string $email = null): array
    {
        return $this->postJson('/api/conflict-checks', ['parties' => [['name' => $name, 'email' => $email]]])
            ->assertCreated()
            ->json('data.results.0.hits');
    }

    public function test_an_exact_name_match_is_found_and_labelled_exact(): void
    {
        $elena = $this->contact(['first_name' => 'Elena', 'last_name' => 'Rivera']);

        $hits = $this->search('elena rivera');

        $this->assertCount(1, $hits);
        $this->assertSame($elena->id, $hits[0]['contact_id']);
        $this->assertSame('name', $hits[0]['matched_on']);
        $this->assertSame('exact', $hits[0]['strength']);
    }

    public function test_typos_and_partial_names_still_match(): void
    {
        $this->contact(['first_name' => 'Daniel', 'last_name' => 'Rivera']);

        $this->assertSame('Daniel Rivera', $this->search('Rivira')[0]['display_name'] ?? null);
        $this->assertSame('Daniel Rivera', $this->search('Rivera')[0]['display_name'] ?? null);
        $this->assertSame([], $this->search('Smith'));
    }

    public function test_former_names_match_through_aliases(): void
    {
        $this->contact(['first_name' => 'Elena', 'last_name' => 'Rivera', 'aliases' => ['Elena Morales']]);

        $hit = $this->search('Elena Morales')[0];

        $this->assertSame('Elena Rivera', $hit['display_name']);
        $this->assertSame('alias', $hit['matched_on']);
        $this->assertSame('Elena Morales', $hit['matched_value']);
        $this->assertSame('exact', $hit['strength']);
    }

    public function test_an_email_match_is_found_even_under_a_different_name(): void
    {
        $this->contact(['first_name' => 'Maria', 'last_name' => 'Rivera', 'email' => 'maria@example.test']);

        $hit = $this->search('M. Lopez', 'MARIA@example.test')[0];

        $this->assertSame('email', $hit['matched_on']);
        $this->assertSame('exact', $hit['strength']);
    }

    public function test_archived_contacts_are_searched_because_former_clients_count(): void
    {
        $this->contact(['first_name' => 'Old', 'last_name' => 'Client', 'archived_at' => now()]);

        $hit = $this->search('Old Client')[0];

        $this->assertTrue($hit['archived']);
    }

    public function test_another_firms_contacts_never_appear(): void
    {
        $this->contact(['first_name' => 'Secret', 'last_name' => 'Client'], $this->member(Role::Owner));

        $this->assertSame([], $this->search('Secret Client'));
    }

    public function test_every_party_is_searched_and_the_check_is_stored_with_an_audit_entry(): void
    {
        $this->contact(['first_name' => 'Elena', 'last_name' => 'Rivera']);

        $response = $this->postJson('/api/conflict-checks', [
            'subject' => 'Guardianship — Elena Rivera',
            'parties' => [['name' => 'Elena Rivera'], ['name' => 'Nobody Known']],
        ])->assertCreated()
            ->assertJsonPath('data.hit_count', 1)
            ->assertJsonPath('data.results.1.party.name', 'Nobody Known')
            ->assertJsonPath('data.results.1.hits', [])
            ->assertJsonPath('data.decision', null);

        $check = ConflictCheck::findOrFail($response->json('data.id'));
        $this->assertSame($this->lawyer->id, $check->created_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'conflict_check.run', 'subject_id' => $check->id]);
    }

    public function test_results_are_a_snapshot_that_later_edits_do_not_change(): void
    {
        $contact = $this->contact(['first_name' => 'Elena', 'last_name' => 'Rivera']);
        $id = $this->postJson('/api/conflict-checks', ['parties' => [['name' => 'Elena Rivera']]])->json('data.id');

        $contact->update(['last_name' => 'Renamed']);

        $this->getJson("/api/conflict-checks/{$id}")
            ->assertJsonPath('data.results.0.hits.0.display_name', 'Elena Rivera');
    }

    public function test_at_least_one_named_party_is_required(): void
    {
        $this->postJson('/api/conflict-checks', ['parties' => []])
            ->assertJsonValidationErrors(['parties' => 'Add at least one person or organization to search for.']);

        $this->postJson('/api/conflict-checks', ['parties' => [['email' => 'x@example.test']]])
            ->assertJsonValidationErrors(['parties.0.name' => 'Each party needs a name.']);
    }

    public function test_a_paralegal_can_run_a_check_but_not_decide_it(): void
    {
        $paralegal = $this->member(Role::Paralegal, $this->lawyer->currentFirm);
        $this->actingAs($paralegal);

        $id = $this->postJson('/api/conflict-checks', ['parties' => [['name' => 'Anyone']]])->assertCreated()->json('data.id');

        $this->postJson("/api/conflict-checks/{$id}/decision", ['decision' => 'clear'])->assertForbidden();
        $this->assertNull(ConflictCheck::find($id)->decision);
    }

    public function test_a_lawyer_records_a_decision_once(): void
    {
        $check = ConflictCheck::factory()->for($this->lawyer->currentFirm)->create(['created_by' => $this->lawyer->id]);

        $this->postJson("/api/conflict-checks/{$check->id}/decision", ['decision' => 'clear'])
            ->assertOk()
            ->assertJsonPath('data.decision', 'clear')
            ->assertJsonPath('data.decided_by', $this->lawyer->name);

        $this->assertDatabaseHas('audit_logs', ['action' => 'conflict_check.decided', 'subject_id' => $check->id]);

        $this->postJson("/api/conflict-checks/{$check->id}/decision", ['decision' => 'conflict', 'note' => 'Changed my mind'])
            ->assertConflict();
        $this->assertSame('clear', $check->fresh()->decision->value);
    }

    #[DataProvider('decisionsNeedingANote')]
    public function test_conflicts_and_waivers_must_be_explained(string $decision): void
    {
        $check = ConflictCheck::factory()->for($this->lawyer->currentFirm)->create(['created_by' => $this->lawyer->id]);

        $this->postJson("/api/conflict-checks/{$check->id}/decision", ['decision' => $decision])
            ->assertJsonValidationErrors(['note' => 'Explain the conflict, or how informed consent was obtained for a waiver.']);
    }

    public static function decisionsNeedingANote(): array
    {
        return ['conflict' => ['conflict'], 'waived' => ['waived']];
    }

    public function test_another_firms_checks_look_like_they_do_not_exist(): void
    {
        $outsider = $this->member(Role::Owner);
        $theirs = ConflictCheck::factory()->for($outsider->currentFirm)->create(['created_by' => $outsider->id]);

        $this->getJson('/api/conflict-checks')->assertJsonCount(0, 'data');
        $this->getJson("/api/conflict-checks/{$theirs->id}")->assertNotFound();
        $this->postJson("/api/conflict-checks/{$theirs->id}/decision", ['decision' => 'clear'])->assertNotFound();
    }

    public function test_the_list_shows_newest_first_without_the_heavy_results(): void
    {
        ConflictCheck::factory()->for($this->lawyer->currentFirm)->create(['created_by' => $this->lawyer->id, 'subject' => 'First']);
        ConflictCheck::factory()->for($this->lawyer->currentFirm)->create(['created_by' => $this->lawyer->id, 'subject' => 'Second']);

        $this->getJson('/api/conflict-checks')
            ->assertOk()
            ->assertJsonPath('data.*.subject', ['Second', 'First'])
            ->assertJsonMissingPath('data.0.results');
    }
}
