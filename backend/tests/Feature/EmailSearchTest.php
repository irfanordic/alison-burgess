<?php

namespace Tests\Feature;

use App\Enums\EmailFilingStatus;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\EmailFiling;
use App\Models\EmailMessage;
use App\Models\EmailThread;
use App\Models\Matter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Concerns\GmailFixtures;
use Tests\TestCase;

class EmailSearchTest extends TestCase
{
    use GmailFixtures, RefreshDatabase;

    private User $lawyer;

    private Matter $matter;

    /** @var array<string, array<string, mixed>> what the fake Gmail holds: id => API message */
    private array $mailbox = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->lawyer = $this->member(Role::Lawyer);
        // Closed: the automatic matching ignores it, which is exactly when filing by hand is needed.
        $this->matter = Matter::factory()->for($this->lawyer->currentFirm)->create(['status' => Matter::STATUS_CLOSED]);
        $this->actingAs($this->lawyer);
    }

    private function fakeGmail(): void
    {
        Http::fake([
            self::GMAIL_API.'/messages/*' => fn (Request $request) => Http::response($this->mailbox[basename(parse_url($request->url(), PHP_URL_PATH))]),
            self::GMAIL_API.'/messages*' => fn () => Http::response(['messages' => array_map(fn ($id) => ['id' => $id], array_keys($this->mailbox))]),
            self::GMAIL_API.'/threads/*' => fn (Request $request) => Http::response(['messages' => array_values(array_map(
                fn (array $message) => ['id' => $message['id']],
                array_filter($this->mailbox, fn (array $message) => $message['threadId'] === basename(parse_url($request->url(), PHP_URL_PATH))),
            ))]),
        ]);
    }

    private function fillMailbox(): void
    {
        $this->mailbox = [
            'm2' => $this->gmailApiMessage('m2', 't1', 'Maria Rivera <maria.rivera@example.test>', 'alison@gmail.test', 'Re: Mom’s will', hoursAgo: 3),
            'm1' => $this->gmailApiMessage('m1', 't1', 'alison@gmail.test', 'maria.rivera@example.test', 'Mom’s will', hoursAgo: 30),
            'm3' => $this->gmailApiMessage('m3', 't2', 'Maria Rivera <maria.rivera@example.test>', 'alison@gmail.test', 'Thank you', hoursAgo: 50),
        ];
    }

    public function test_searching_lists_conversations_from_my_gmail_without_storing_anything(): void
    {
        $this->gmailAccount($this->lawyer);
        $this->fillMailbox();
        $this->fakeGmail();

        $this->getJson("/api/matters/{$this->matter->id}/emails/search?q=".urlencode('from:maria'))
            ->assertOk()
            ->assertJsonCount(2, 'data') // three messages, two conversations
            ->assertJsonPath('data.0.gmail_thread_id', 't1')
            ->assertJsonPath('data.0.subject', 'Re: Mom’s will') // the newest message of the conversation
            ->assertJsonPath('data.0.from', 'Maria Rivera')
            ->assertJsonPath('data.0.filed_on_this_matter', false)
            ->assertJsonPath('data.1.gmail_thread_id', 't2');

        Http::assertSent(fn (Request $request) => str_contains($request->url(), self::GMAIL_API.'/messages?') && str_contains(urldecode($request->url()), 'q=from:maria'));
        $this->assertSame(0, EmailMessage::count());
        $this->assertSame(0, EmailThread::count());
    }

    public function test_filing_by_hand_saves_the_whole_conversation_for_the_firm(): void
    {
        $this->gmailAccount($this->lawyer);
        $this->fillMailbox();
        $this->fakeGmail();

        $this->postJson("/api/matters/{$this->matter->id}/emails", ['gmail_thread_id' => 't1'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'filed')
            ->assertJsonPath('data.decided_by', $this->lawyer->name)
            ->assertJsonPath('data.thread.subject', 'Mom’s will') // a conversation keeps its first subject
            ->assertJsonPath('data.thread.message_count', 2);

        $this->assertEqualsCanonicalizing(['m1', 'm2'], EmailMessage::pluck('gmail_message_id')->all());
        $this->assertTrue(AuditLog::where('action', 'email.filed')->sole()->metadata['by_hand']);
        $this->getJson("/api/matters/{$this->matter->id}/emails/search?q=maria")->assertJsonPath('data.0.filed_on_this_matter', true);

        // Filed means shared: a colleague sees it on the matter.
        $this->actingAs($this->member(Role::Paralegal, $this->lawyer->currentFirm));
        $this->getJson("/api/matters/{$this->matter->id}/emails")->assertJsonCount(1, 'data');
    }

    public function test_a_dismissed_suggestion_can_still_be_filed_by_hand(): void
    {
        $account = $this->gmailAccount($this->lawyer);
        $this->fillMailbox();
        $this->fakeGmail();
        $this->postJson("/api/matters/{$this->matter->id}/emails", ['gmail_thread_id' => 't1'])->assertCreated();
        $filing = EmailFiling::sole();
        $filing->forceFill(['status' => EmailFilingStatus::Dismissed])->save();
        Http::fake(); // starts a fresh request history (the stubs above still answer)

        $this->postJson("/api/matters/{$this->matter->id}/emails", ['gmail_thread_id' => 't1'])->assertCreated();

        $this->assertSame(EmailFilingStatus::Filed, $filing->fresh()->status);
        $this->assertSame(1, EmailFiling::count());
        // Both messages were already stored, so none was downloaded again.
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/messages/'));
        $this->assertSame($account->id, EmailThread::sole()->gmail_account_id);

        $this->postJson("/api/matters/{$this->matter->id}/emails", ['gmail_thread_id' => 't1'])->assertConflict();
    }

    public function test_a_conversation_gmail_doesnt_know_is_refused(): void
    {
        $this->gmailAccount($this->lawyer);
        Http::fake([self::GMAIL_API.'/threads/*' => Http::response(['error' => ['code' => 404, 'message' => 'Requested entity was not found.']], 404)]);

        $this->postJson("/api/matters/{$this->matter->id}/emails", ['gmail_thread_id' => 'nope'])->assertUnprocessable();

        $this->assertSame(0, EmailFiling::count());
    }

    public function test_a_gmail_outage_is_explained_rather_than_crashing(): void
    {
        Sleep::fake(); // the client retries Google's server errors after a pause; don't actually wait
        $this->gmailAccount($this->lawyer);
        Http::fake([self::GMAIL_API.'/messages*' => Http::response('Backend Error', 503)]);

        $this->getJson("/api/matters/{$this->matter->id}/emails/search?q=maria")
            ->assertStatus(502)
            ->assertJsonPath('message', 'Gmail didn’t answer. Please try again in a moment.');
    }

    public function test_it_needs_my_own_working_gmail_connection(): void
    {
        $url = "/api/matters/{$this->matter->id}/emails";

        $this->getJson("{$url}/search?q=maria")->assertConflict();
        $this->postJson($url, ['gmail_thread_id' => 't1'])->assertConflict();

        $this->gmailAccount($this->lawyer, ['needs_reconnect_at' => now()]);
        $this->getJson("{$url}/search?q=maria")->assertConflict()->assertJsonPath('message', 'Google stopped accepting our access. Reconnect your Gmail in Settings → Email.');

        // A thread id is a Gmail id, never a search or a path.
        $this->postJson($url, ['gmail_thread_id' => '../profile'])->assertJsonValidationErrors('gmail_thread_id');

        $this->actingAs($this->member(Role::Owner)); // another firm
        $this->getJson("{$url}/search?q=maria")->assertNotFound();
    }
}
