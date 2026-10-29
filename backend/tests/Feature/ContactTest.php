<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactTest extends TestCase
{
    use RefreshDatabase;

    private User $paralegal;

    protected function setUp(): void
    {
        parent::setUp();
        // Day-to-day contact work is done by every role, so tests use the least privileged one.
        $this->paralegal = $this->member(Role::Paralegal);
        $this->actingAs($this->paralegal);
    }

    private function contactFor(User $user, array $attributes = []): Contact
    {
        return Contact::factory()->for($user->currentFirm)->create($attributes);
    }

    public function test_guests_cannot_reach_contacts(): void
    {
        auth()->guard('web')->logout();

        $this->getJson('/api/contacts')->assertUnauthorized();
    }

    public function test_a_person_can_be_created_with_aliases_and_a_date_of_birth(): void
    {
        $this->postJson('/api/contacts', [
            'type' => 'person',
            'first_name' => 'Elena',
            'last_name' => 'Rivera',
            'aliases' => ['Elena Morales', '  ', 'E. Rivera '],
            'email' => 'elena@example.test',
            'state' => 'ma',
            'date_of_birth' => '1945-03-02',
        ])
            ->assertCreated()
            ->assertJsonPath('data.display_name', 'Elena Rivera')
            ->assertJsonPath('data.aliases', ['Elena Morales', 'E. Rivera'])
            ->assertJsonPath('data.state', 'MA')
            ->assertJsonPath('data.date_of_birth', '1945-03-02');

        $contact = Contact::sole();
        $this->assertSame($this->paralegal->current_firm_id, $contact->firm_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'contact.created', 'subject_id' => $contact->id]);
    }

    public function test_an_organization_needs_only_a_name_and_ignores_person_fields(): void
    {
        $this->postJson('/api/contacts', [
            'type' => 'organization',
            'organization_name' => 'Suffolk Probate and Family Court',
            'first_name' => 'Stray',
        ])
            ->assertCreated()
            ->assertJsonPath('data.display_name', 'Suffolk Probate and Family Court')
            ->assertJsonPath('data.first_name', null);
    }

    public function test_names_required_for_each_type_have_clear_messages(): void
    {
        $this->postJson('/api/contacts', ['type' => 'person'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'first_name' => 'A person needs a first name.',
                'last_name' => 'A person needs a last name.',
            ]);

        $this->postJson('/api/contacts', ['type' => 'organization'])
            ->assertJsonValidationErrors(['organization_name' => 'An organization needs a name.']);

        $this->postJson('/api/contacts', [])->assertJsonValidationErrors(['type']);
        $this->assertDatabaseCount('contacts', 0);
    }

    public function test_a_date_of_birth_must_be_in_the_past(): void
    {
        $this->postJson('/api/contacts', [
            'type' => 'person', 'first_name' => 'A', 'last_name' => 'B', 'date_of_birth' => now()->addDay()->format('Y-m-d'),
        ])->assertJsonValidationErrors(['date_of_birth']);
    }

    public function test_the_list_is_sorted_searchable_and_hides_archived_contacts(): void
    {
        $this->contactFor($this->paralegal, ['first_name' => 'Zoe', 'last_name' => 'Adams', 'aliases' => ['Zoe Morales']]);
        $this->contactFor($this->paralegal, ['first_name' => 'Daniel', 'last_name' => 'Rivera']);
        $this->contactFor($this->paralegal, ['first_name' => 'Maria', 'last_name' => 'Rivera', 'email' => 'm@riv.test']);
        $this->contactFor($this->paralegal, ['first_name' => 'Old', 'last_name' => 'Rivera'])->forceFill(['archived_at' => now()])->save();

        $this->getJson('/api/contacts')
            ->assertOk()
            ->assertJsonPath('data.*.display_name', ['Daniel Rivera', 'Maria Rivera', 'Zoe Adams']);

        $this->getJson('/api/contacts?q=RIVERA')->assertJsonPath('data.*.display_name', ['Daniel Rivera', 'Maria Rivera']);
        $this->getJson('/api/contacts?q=riv.test')->assertJsonPath('data.*.display_name', ['Maria Rivera']);
        $this->getJson('/api/contacts?q=morales')->assertJsonPath('data.*.display_name', ['Zoe Adams']);
        $this->getJson('/api/contacts?q=rivera&archived=1')->assertJsonCount(3, 'data');
    }

    public function test_search_treats_wildcard_characters_literally(): void
    {
        $this->contactFor($this->paralegal, ['first_name' => 'Ann', 'last_name' => 'Lee']);

        $this->getJson('/api/contacts?q=%25')->assertJsonCount(0, 'data');
        $this->getJson('/api/contacts?q=_')->assertJsonCount(0, 'data');
    }

    public function test_another_firms_contacts_look_like_they_do_not_exist(): void
    {
        $theirs = $this->contactFor($this->member(Role::Owner));

        $this->getJson('/api/contacts')->assertJsonCount(0, 'data');
        $this->getJson("/api/contacts/{$theirs->id}")->assertNotFound();
        $this->putJson("/api/contacts/{$theirs->id}", ['type' => 'organization', 'organization_name' => 'Hacked'])->assertNotFound();
        $this->deleteJson("/api/contacts/{$theirs->id}")->assertNotFound();

        $this->assertNull($theirs->fresh()->archived_at);
        $this->assertNotSame('Hacked', $theirs->fresh()->display_name);
    }

    public function test_an_update_records_only_the_changed_fields_in_the_audit_log(): void
    {
        $contact = $this->contactFor($this->paralegal, ['first_name' => 'Maria', 'last_name' => 'Rivera', 'phone' => '617-555-0100']);

        $this->putJson("/api/contacts/{$contact->id}", [
            'type' => 'person', 'first_name' => 'Maria', 'last_name' => 'Rivera-Lopez', 'phone' => '617-555-0100',
            'email' => $contact->email, 'city' => 'Boston', 'state' => 'MA',
        ])
            ->assertOk()
            ->assertJsonPath('data.display_name', 'Maria Rivera-Lopez');

        $log = AuditLog::where('action', 'contact.updated')->sole();
        $this->assertSame(['last_name' => 'Rivera', 'display_name' => 'Maria Rivera'], $log->before);
        $this->assertSame(['last_name' => 'Rivera-Lopez', 'display_name' => 'Maria Rivera-Lopez'], $log->after);
    }

    public function test_deleting_archives_the_contact_instead(): void
    {
        $contact = $this->contactFor($this->paralegal);

        $this->deleteJson("/api/contacts/{$contact->id}")->assertNoContent();

        $this->assertNotNull($contact->fresh()->archived_at);
        $this->assertDatabaseHas('contacts', ['id' => $contact->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'contact.archived', 'subject_id' => $contact->id]);
        $this->getJson("/api/contacts/{$contact->id}")->assertOk();
    }
}
