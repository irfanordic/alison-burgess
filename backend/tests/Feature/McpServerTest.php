<?php

namespace Tests\Feature;

use App\Enums\DeadlineOwner;
use App\Enums\PracticeArea;
use App\Enums\Role;
use App\Enums\TriggerDate;
use App\Mcp\Servers\FirmServer;
use App\Mcp\Tools\GetMatter;
use App\Mcp\Tools\SearchMatters;
use App\Mcp\Tools\UpcomingDeadlines;
use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\Deadline;
use App\Models\Event;
use App\Models\Matter;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class McpServerTest extends TestCase
{
    use RefreshDatabase;

    private User $lawyer;

    protected function setUp(): void
    {
        parent::setUp();
        // Thursday Nov 5, 2026, mid-afternoon in Boston.
        Carbon::setTestNow(Carbon::parse('2026-11-05 15:00', 'America/New_York'));
        $this->lawyer = $this->member(Role::Lawyer);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function matter(string $title, ?User $user = null, array $attributes = []): Matter
    {
        return Matter::factory()->for(($user ?? $this->lawyer)->currentFirm)->create(['title' => $title, ...$attributes]);
    }

    private function deadline(Matter $matter, string $title, ?string $dueOn): Deadline
    {
        return Deadline::create([
            'firm_id' => $matter->firm_id, 'matter_id' => $matter->id, 'title' => $title,
            'owner' => DeadlineOwner::Us, 'due_on' => $dueOn,
        ]);
    }

    // --- The HTTP door: who may talk to the server at all -------------------

    /** @return array<string, mixed> */
    private function ping(): array
    {
        return ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'];
    }

    public function test_a_request_without_a_token_is_refused(): void
    {
        $this->postJson('/mcp', $this->ping())->assertUnauthorized();
    }

    public function test_the_browser_login_cookie_is_not_enough(): void
    {
        $this->actingAs($this->lawyer, 'web')->postJson('/mcp', $this->ping())->assertUnauthorized();
    }

    public function test_a_token_made_for_something_else_is_refused(): void
    {
        $token = $this->lawyer->createToken('other', ['something-else'])->plainTextToken;

        $this->withToken($token)->postJson('/mcp', $this->ping())->assertForbidden();
    }

    public function test_an_mcp_token_lists_the_tools(): void
    {
        $token = $this->lawyer->createToken('mcp', [FirmServer::TOKEN_ABILITY])->plainTextToken;

        $response = $this->withToken($token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);

        $response->assertOk();
        $this->assertEqualsCanonicalizing(
            ['search_matters', 'get_matter', 'upcoming_deadlines'],
            array_column($response->json('result.tools'), 'name'),
        );
    }

    // --- The tools ----------------------------------------------------------

    public function test_search_finds_matters_by_title_and_only_in_the_users_firm(): void
    {
        $this->matter('Guardianship — Rivera', attributes: ['practice_area' => PracticeArea::Guardianship]);
        $this->matter('Estate plan — Chen');
        $this->matter('Guardianship — Rivera (other firm)', $this->member(Role::Owner));

        FirmServer::actingAs($this->lawyer)
            ->tool(SearchMatters::class, ['query' => 'Rivera'])
            ->assertOk()
            ->assertSee('Guardianship — Rivera')
            ->assertDontSee(['Chen', 'other firm']);
    }

    public function test_get_matter_shows_people_by_name_and_role_but_not_their_contact_details(): void
    {
        $matter = $this->matter('Guardianship — Rivera');
        $contact = Contact::factory()->for($this->lawyer->currentFirm)->create([
            'first_name' => 'Maria', 'last_name' => 'Rivera', 'email' => 'maria@example.test', 'notes' => 'Secret note',
        ]);
        $participant = $matter->participants()->make(['contact_id' => $contact->id, 'role' => 'respondent', 'notes' => 'Private']);
        $participant->forceFill(['firm_id' => $matter->firm_id])->save();
        $this->deadline($matter, 'Hearing must start', '2026-11-12');

        FirmServer::actingAs($this->lawyer)
            ->tool(GetMatter::class, ['reference' => $matter->reference])
            ->assertOk()
            ->assertSee(['Maria Rivera', 'Respondent', 'Hearing must start', 'unconfirmed'])
            ->assertDontSee(['maria@example.test', 'Secret note', 'Private']);
    }

    public function test_get_matter_cannot_reach_another_firms_matter(): void
    {
        $theirs = $this->matter('Their case', $this->member(Role::Owner));

        FirmServer::actingAs($this->lawyer)
            ->tool(GetMatter::class, ['reference' => $theirs->reference])
            ->assertHasErrors(["No matter with reference {$theirs->reference} in this firm."])
            ->assertDontSee('Their case');
    }

    public function test_upcoming_deadlines_splits_overdue_from_upcoming_within_the_window(): void
    {
        $matter = $this->matter('Guardianship — Rivera');
        $this->deadline($matter, 'Missed filing', '2026-11-02');
        $this->deadline($matter, 'Care plan due', '2026-11-10');
        $this->deadline($matter, 'Far away', '2026-12-30');
        $task = new Task(['title' => 'Call the doctor', 'due_on' => '2026-11-06']);
        $task->forceFill(['matter_id' => $matter->id, 'firm_id' => $matter->firm_id])->save();
        $event = new Event(['kind' => 'hearing', 'title' => 'Hearing', 'date' => '2026-11-09', 'starts_at' => '09:30']);
        $event->forceFill(['matter_id' => $matter->id, 'firm_id' => $matter->firm_id])->save();

        // Through the real HTTP door, so this also proves a full tools/call round trip.
        $token = $this->lawyer->createToken('mcp', [FirmServer::TOKEN_ABILITY])->plainTextToken;
        $response = $this->withToken($token)->postJson('/mcp', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => 'upcoming_deadlines', 'arguments' => ['days' => 7]],
        ])->assertOk();
        $result = json_decode($response->json('result.content.0.text'), true);

        $this->assertSame('2026-11-12', $result['through']);
        $this->assertSame(['Missed filing'], array_column($result['overdue'], 'title'));
        $this->assertSame(['Call the doctor', 'Hearing', 'Care plan due'], array_column($result['upcoming'], 'title'));
        $this->assertSame(['09:30', 'Hearing'], [$result['upcoming'][1]['starts_at'], $result['upcoming'][1]['title']]);
        $this->assertSame([], $result['waiting_for_a_date']);
    }

    public function test_upcoming_deadlines_always_lists_deadlines_still_waiting_for_a_date(): void
    {
        $matter = $this->matter('Commitment defense — Avery', attributes: ['practice_area' => PracticeArea::MentalHealth]);
        $deadline = $this->deadline($matter, 'Commitment hearing must start', null);
        $deadline->forceFill(['trigger' => TriggerDate::PetitionFiled])->save();

        FirmServer::actingAs($this->lawyer)
            ->tool(UpcomingDeadlines::class, ['days' => 1])
            ->assertOk()
            ->assertSee(['waiting_for_a_date', 'Commitment hearing must start', 'Petition filed']);
    }

    public function test_upcoming_deadlines_rejects_a_window_that_is_too_long(): void
    {
        FirmServer::actingAs($this->lawyer)
            ->tool(UpcomingDeadlines::class, ['days' => 365])
            ->assertHasErrors();
    }

    public function test_every_tool_call_is_written_to_the_audit_log(): void
    {
        FirmServer::actingAs($this->lawyer)->tool(SearchMatters::class, ['query' => 'Rivera']);

        $this->actingAs($this->lawyer);
        $log = AuditLog::query()->where('action', 'mcp.tool_called')->sole();
        $this->assertSame($this->lawyer->id, $log->user_id);
        $this->assertSame($this->lawyer->current_firm_id, $log->firm_id);
        $this->assertSame(['tool' => 'search_matters', 'arguments' => ['query' => 'Rivera']], $log->metadata);
    }

    public function test_a_user_who_left_the_firm_is_refused(): void
    {
        $this->lawyer->memberships()->delete();

        FirmServer::actingAs($this->lawyer->fresh())
            ->tool(SearchMatters::class)
            ->assertHasErrors(['This account is not a member of a firm.']);
    }

    // --- The token command --------------------------------------------------

    public function test_the_token_command_issues_and_revokes_mcp_tokens(): void
    {
        $this->artisan('mcp:token', ['email' => $this->lawyer->email])->assertSuccessful();
        $this->assertTrue($this->lawyer->tokens()->sole()->can(FirmServer::TOKEN_ABILITY));

        $this->artisan('mcp:token', ['email' => $this->lawyer->email, '--revoke' => true])->assertSuccessful();
        $this->assertSame(0, $this->lawyer->tokens()->count());
    }

    public function test_the_token_command_refuses_unknown_people(): void
    {
        $this->artisan('mcp:token', ['email' => 'nobody@example.test'])->assertFailed();
    }
}
