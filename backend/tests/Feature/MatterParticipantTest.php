<?php

namespace Tests\Feature;

use App\Enums\ParticipantRole;
use App\Enums\Role;
use App\Models\Contact;
use App\Models\Matter;
use App\Models\MatterParticipant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MatterParticipantTest extends TestCase
{
    use RefreshDatabase;

    private User $paralegal;

    private Matter $matter;

    private MatterParticipant $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->paralegal = $this->member(Role::Paralegal);
        $this->actingAs($this->paralegal);

        $this->matter = Matter::factory()->for($this->paralegal->currentFirm)->create(['title' => 'Guardianship defense']);
        $this->client = $this->matter->participants()->create([
            'contact_id' => $this->contact('Elena Rivera')->id,
            'role' => ParticipantRole::Client,
        ]);
    }

    private function contact(string $name, ?User $owner = null): Contact
    {
        [$first, $last] = explode(' ', $name);

        return Contact::factory()->for(($owner ?? $this->paralegal)->currentFirm)->create(['first_name' => $first, 'last_name' => $last]);
    }

    public function test_a_participant_can_be_added_with_a_role(): void
    {
        $daniel = $this->contact('Daniel Rivera');

        $this->postJson("/api/matters/{$this->matter->id}/participants", ['contact_id' => $daniel->id, 'role' => 'petitioner', 'notes' => 'Son'])
            ->assertCreated()
            ->assertJsonPath('data.role', 'petitioner')
            ->assertJsonPath('data.role_label', 'Petitioner')
            ->assertJsonPath('data.contact.display_name', 'Daniel Rivera');

        $this->assertDatabaseHas('audit_logs', ['action' => 'participant.added', 'subject_id' => $this->matter->id]);
    }

    public function test_one_person_can_hold_two_roles_but_not_the_same_role_twice(): void
    {
        $elenaId = $this->client->contact_id;

        $this->postJson("/api/matters/{$this->matter->id}/participants", ['contact_id' => $elenaId, 'role' => 'respondent'])
            ->assertCreated();

        $this->postJson("/api/matters/{$this->matter->id}/participants", ['contact_id' => $elenaId, 'role' => 'client'])
            ->assertJsonValidationErrors(['role' => 'This person already has that role in this matter.']);
    }

    public function test_another_firms_contact_cannot_be_added(): void
    {
        $theirs = $this->contact('Secret Person', $this->member(Role::Owner));

        $this->postJson("/api/matters/{$this->matter->id}/participants", ['contact_id' => $theirs->id, 'role' => 'other'])
            ->assertJsonValidationErrors(['contact_id' => 'Choose someone from your contacts.']);
    }

    public function test_a_participant_can_be_removed_but_not_the_last_client(): void
    {
        $doctor = $this->matter->participants()->create(['contact_id' => $this->contact('Priya Patel')->id, 'role' => ParticipantRole::Clinician]);

        $this->deleteJson("/api/matters/{$this->matter->id}/participants/{$doctor->id}")->assertNoContent();
        $this->assertModelMissing($doctor);
        $this->assertDatabaseHas('audit_logs', ['action' => 'participant.removed', 'subject_id' => $this->matter->id]);

        $this->deleteJson("/api/matters/{$this->matter->id}/participants/{$this->client->id}")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'A matter needs at least one client. Add another client first.');
        $this->assertModelExists($this->client);
    }

    public function test_a_participant_can_only_be_removed_through_its_own_matter(): void
    {
        $otherMatter = Matter::factory()->for($this->paralegal->currentFirm)->create();
        $doctor = $this->matter->participants()->create(['contact_id' => $this->contact('Priya Patel')->id, 'role' => ParticipantRole::Clinician]);

        $this->deleteJson("/api/matters/{$otherMatter->id}/participants/{$doctor->id}")->assertNotFound();
        $this->assertModelExists($doctor);
    }
}
