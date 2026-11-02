<?php

namespace Tests\Feature;

use App\Enums\EmailFilingStatus;
use App\Enums\ParticipantRole;
use App\Enums\Role;
use App\Jobs\SyncGmailMailbox;
use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\EmailFiling;
use App\Models\EmailMessage;
use App\Models\EmailThread;
use App\Models\Firm;
use App\Models\GmailAccount;
use App\Models\Matter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GmailSyncTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'gmail.googleapis.com/gmail/v1/users/me/messages';

    private User $lawyer;

    private Firm $firm;

    /** @var array<string, array<string, mixed>> what the fake Gmail holds: id => API message */
    private array $mailbox = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->lawyer = $this->member(Role::Lawyer);
        $this->firm = $this->lawyer->currentFirm;
        // No actingAs: the sync runs in a queue worker, with nobody logged in.
    }

    private function contact(string $email, ?Firm $firm = null): Contact
    {
        $contact = Contact::factory()->make(['email' => $email]);
        $contact->firm_id = ($firm ?? $this->firm)->id;
        $contact->save();

        return $contact;
    }

    /** @param  list<Contact>  $people */
    private function matter(array $people, string $status = Matter::STATUS_OPEN, ?Firm $firm = null): Matter
    {
        $matter = Matter::factory()->for($firm ?? $this->firm)->create(['status' => $status]);
        foreach ($people as $contact) {
            $participant = $matter->participants()->make(['contact_id' => $contact->id, 'role' => ParticipantRole::Client]);
            $participant->firm_id = $matter->firm_id;
            $participant->save();
        }

        return $matter;
    }

    private function account(array $attributes = []): GmailAccount
    {
        $account = new GmailAccount;
        $account->forceFill([
            'firm_id' => $this->firm->id,
            'user_id' => $this->lawyer->id,
            'email' => 'alison@gmail.test',
            'access_token' => 'access-123',
            'refresh_token' => 'refresh-456',
            'token_expires_at' => now()->addHour(),
            ...$attributes,
        ])->save();

        return $account;
    }

    /** A message as Gmail's API returns it (format=full). */
    private function gmailMessage(string $id, string $threadId, string $from, string $to, string $subject = 'Mom’s hearing'): array
    {
        return [
            'id' => $id,
            'threadId' => $threadId,
            'internalDate' => (string) (now()->subHours(2)->getTimestamp() * 1000),
            'snippet' => 'Can we talk before the hearing?',
            'payload' => [
                'mimeType' => 'text/plain',
                'headers' => [
                    ['name' => 'From', 'value' => $from],
                    ['name' => 'To', 'value' => $to],
                    ['name' => 'Subject', 'value' => $subject],
                ],
                'body' => ['data' => rtrim(strtr(base64_encode('Can we talk before the hearing?'), '+/', '-_'), '=')],
            ],
        ];
    }

    /** Fakes Gmail's search and read endpoints, answering from $this->mailbox. */
    private function fakeMailbox(): void
    {
        Http::fake([
            // More specific pattern first: the first match wins.
            self::API.'/*' => fn (Request $request) => Http::response($this->mailbox[basename(parse_url($request->url(), PHP_URL_PATH))]),
            // Like Gmail: only messages with one of the searched addresses on them.
            self::API.'*' => function (Request $request) {
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
                if (! isset($query['q'])) {
                    return null; // "/messages/m1" also matches this pattern; the stub above answers it
                }
                $hits = array_filter($this->mailbox, fn (array $message) => collect($message['payload']['headers'])
                    ->contains(fn (array $header) => preg_match_all('/[\w.+-]+@[\w.-]+/', $header['value'], $found) && array_intersect(array_map('strtolower', $found[0]), $this->searchedAddresses($query['q'])) !== []));

                return Http::response(['messages' => array_map(fn ($id) => ['id' => $id, 'threadId' => 'x'], array_keys($hits))]);
            },
            'gmail.googleapis.com/gmail/v1/users/me/threads/*' => fn (Request $request) => Http::response(['messages' => array_values(array_map(
                fn (array $message) => ['id' => $message['id']],
                array_filter($this->mailbox, fn (array $message) => $message['threadId'] === basename(parse_url($request->url(), PHP_URL_PATH))),
            ))]),
        ]);
    }

    /** @return list<string> the addresses in a "{from:a to:a cc:a}" search */
    private function searchedAddresses(string $query): array
    {
        preg_match_all('/(?:from|to|cc):(\S+?)(?=[\s}])/', $query, $matches);

        return array_values(array_unique($matches[1]));
    }

    /** @return list<string> the Gmail searches that were sent */
    private function searches(): array
    {
        return Http::recorded(fn (Request $request) => str_contains($request->url(), self::API.'?'))
            ->map(function (array $pair) {
                parse_str((string) parse_url($pair[0]->url(), PHP_URL_QUERY), $query);

                return $query['q'];
            })
            ->values()
            ->all();
    }

    public function test_new_emails_with_people_on_open_matters_are_stored_and_suggested(): void
    {
        $maria = $this->contact('Maria.Rivera@Example.test'); // stored with capitals; Gmail addresses are lower-case
        $guardianship = $this->matter([$maria]);
        $estatePlan = $this->matter([$maria]); // Maria is on two open matters
        $this->matter([$this->contact('old.client@example.test')], Matter::STATUS_CLOSED);
        $this->matter([$this->contact('someone@other-firm.test', $otherFirm = Firm::factory()->create())], firm: $otherFirm);
        $account = $this->account();
        $this->fakeMailbox();
        $this->mailbox['m1'] = $this->gmailMessage('m1', 't1', 'Maria Rivera <maria.rivera@example.test>', 'alison@gmail.test');
        $this->freezeTime();

        SyncGmailMailbox::dispatchSync($account->id);

        // We only asked Google about Maria: not the closed matter's client, not another firm's contact.
        [$query] = $this->searches();
        $since = now()->subDays(30)->subHour()->getTimestamp();
        $this->assertSame("after:{$since} {from:maria.rivera@example.test to:maria.rivera@example.test cc:maria.rivera@example.test}", $query);

        $thread = EmailThread::withoutGlobalScopes()->sole();
        $this->assertSame(['t1', 'alison@gmail.test', $this->lawyer->id], [$thread->gmail_thread_id, $thread->mailbox, $thread->owner_user_id]);
        $message = EmailMessage::withoutGlobalScopes()->sole();
        $this->assertSame('Can we talk before the hearing?', $message->body_text);
        $this->assertSame($this->firm->id, $message->firm_id);

        $filings = EmailFiling::withoutGlobalScopes()->orderBy('matter_id')->get();
        $this->assertSame([$guardianship->id, $estatePlan->id], $filings->pluck('matter_id')->all());
        $this->assertSame([EmailFilingStatus::Suggested, EmailFilingStatus::Suggested], $filings->pluck('status')->all());
        $this->assertNotNull($account->fresh()->last_synced_at);
    }

    public function test_the_next_sync_skips_stored_emails_and_never_resuggests_a_dismissed_thread(): void
    {
        $maria = $this->contact('maria.rivera@example.test');
        $matter = $this->matter([$maria]);
        $account = $this->account();
        $this->fakeMailbox();
        $this->mailbox['m1'] = $this->gmailMessage('m1', 't1', 'maria.rivera@example.test', 'alison@gmail.test');
        SyncGmailMailbox::dispatchSync($account->id);
        EmailFiling::withoutGlobalScopes()->update(['status' => EmailFilingStatus::Dismissed->value]);
        $lastRun = $account->fresh()->last_synced_at;

        // A reply in the same conversation arrives.
        $this->mailbox['m2'] = $this->gmailMessage('m2', 't1', 'alison@gmail.test', 'maria.rivera@example.test', 'Re: Mom’s hearing');
        SyncGmailMailbox::dispatchSync($account->id);

        $this->assertStringStartsWith('after:'.$lastRun->subHour()->getTimestamp().' ', $this->searches()[1]); // carries on from the last run
        $this->assertSame(['m1', 'm2'], EmailMessage::withoutGlobalScopes()->orderBy('id')->pluck('gmail_message_id')->all());
        $this->assertCount(1, Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/messages/m1?format=full')));
        $this->assertSame(1, EmailThread::withoutGlobalScopes()->count());
        $this->assertSame(EmailFilingStatus::Dismissed, EmailFiling::withoutGlobalScopes()->sole()->status);
        $this->assertSame($matter->id, EmailFiling::withoutGlobalScopes()->sole()->matter_id);
    }

    public function test_new_replies_in_a_filed_conversation_come_in_even_without_anyone_from_the_matter(): void
    {
        $this->matter([$this->contact('maria.rivera@example.test')]);
        $account = $this->account();
        $this->fakeMailbox();
        $this->mailbox['m1'] = $this->gmailMessage('m1', 't1', 'maria.rivera@example.test', 'alison@gmail.test');
        $this->mailbox['other'] = $this->gmailMessage('other', 't9', 'colleague@lawfirm.test', 'alison@gmail.test', 'Lunch?');
        SyncGmailMailbox::dispatchSync($account->id);
        EmailFiling::withoutGlobalScopes()->update(['status' => EmailFilingStatus::Filed->value]);

        // The lawyer forwards the conversation to a colleague: nobody on the matter is on this message.
        $this->mailbox['m2'] = $this->gmailMessage('m2', 't1', 'alison@gmail.test', 'colleague@lawfirm.test', 'Fwd: Mom’s hearing');
        SyncGmailMailbox::dispatchSync($account->id);

        $this->assertSame(['m1', 'm2'], EmailMessage::withoutGlobalScopes()->orderBy('id')->pluck('gmail_message_id')->all());
        $this->assertSame(2, EmailThread::withoutGlobalScopes()->sole()->messages()->withoutGlobalScopes()->count());
    }

    public function test_an_expired_access_token_is_renewed_before_reading_mail(): void
    {
        $this->matter([$this->contact('maria.rivera@example.test')]);
        $account = $this->account(['token_expires_at' => now()->subMinute()]);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'fresh-token', 'expires_in' => 3599, 'scope' => 'https://www.googleapis.com/auth/gmail.readonly']),
            self::API.'*' => Http::response(['resultSizeEstimate' => 0]),
        ]);

        SyncGmailMailbox::dispatchSync($account->id);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://oauth2.googleapis.com/token' && $request['refresh_token'] === 'refresh-456');
        Http::assertSent(fn (Request $request) => str_contains($request->url(), self::API) && $request->hasHeader('Authorization', 'Bearer fresh-token'));
        $account->refresh();
        $this->assertSame('fresh-token', $account->access_token);
        $this->assertSame('refresh-456', $account->refresh_token); // Google didn't send a new one, so we keep ours
        $this->assertTrue($account->token_expires_at->isFuture());
    }

    public function test_when_google_access_is_revoked_syncing_pauses_until_the_member_reconnects(): void
    {
        $this->matter([$this->contact('maria.rivera@example.test')]);
        $account = $this->account(['token_expires_at' => now()->subMinute()]);
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.'], 400)]);

        SyncGmailMailbox::dispatchSync($account->id);

        $this->assertTrue($account->fresh()->needsReconnect());
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'gmail.googleapis.com'));
        $log = AuditLog::withoutGlobalScopes()->where('action', 'gmail.access_lost')->sole();
        $this->assertSame([$this->firm->id, $this->lawyer->id], [$log->firm_id, $log->user_id]);

        // The scheduled run leaves it alone from now on.
        Queue::fake([SyncGmailMailbox::class]);
        $this->artisan('gmail:sync')->assertSuccessful();
        Queue::assertNotPushed(SyncGmailMailbox::class);
    }

    public function test_the_scheduled_command_queues_one_sync_per_connected_mailbox(): void
    {
        $first = $this->account();
        $colleague = $this->member(Role::Paralegal, $this->firm);
        $second = $this->account(['user_id' => $colleague->id, 'email' => 'paralegal@gmail.test']);
        Queue::fake([SyncGmailMailbox::class]);

        $this->artisan('gmail:sync')->expectsOutput('2 mailbox sync(s) queued.')->assertSuccessful();

        Queue::assertPushed(SyncGmailMailbox::class, 2);
        Queue::assertPushed(SyncGmailMailbox::class, fn ($job) => $job->gmailAccountId === $first->id);
        Queue::assertPushed(SyncGmailMailbox::class, fn ($job) => $job->gmailAccountId === $second->id);
    }
}
