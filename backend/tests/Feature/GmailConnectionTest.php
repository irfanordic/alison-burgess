<?php

namespace Tests\Feature;

use App\Enums\EmailFilingStatus;
use App\Enums\Role;
use App\Http\Controllers\GmailConnectionController;
use App\Jobs\SyncGmailMailbox;
use App\Models\AuditLog;
use App\Models\EmailFiling;
use App\Models\EmailThread;
use App\Models\GmailAccount;
use App\Models\Matter;
use App\Models\User;
use App\Support\Gmail\Gmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GmailConnectionTest extends TestCase
{
    use RefreshDatabase;

    private const CALLBACK = '/gmail/callback';

    private const SETTINGS = 'http://localhost:3000/settings/email';

    private User $lawyer;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->lawyer = $this->member(Role::Lawyer);
        $this->actingAs($this->lawyer);
        // As if from our frontend, so Sanctum gives the API call a session (like the real app).
        $this->withHeader('Referer', 'http://localhost:3000');
    }

    /** Starts "Connect Gmail" and returns the state Google would hand back. */
    private function startConnecting(): string
    {
        $url = $this->postJson('/api/gmail/connect')->assertOk()->json('url');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query['state'];
    }

    private function fakeGoogle(string $scope = Gmail::SCOPE, string $mailbox = 'alison@gmail.test'): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'access-123', 'refresh_token' => 'refresh-456', 'expires_in' => 3599, 'scope' => $scope, 'token_type' => 'Bearer',
            ]),
            'gmail.googleapis.com/gmail/v1/users/me/profile' => Http::response(['emailAddress' => $mailbox]),
            'oauth2.googleapis.com/revoke' => Http::response(),
        ]);
    }

    public function test_connecting_sends_the_member_to_google_asking_only_to_read_mail(): void
    {
        $url = $this->postJson('/api/gmail/connect')->assertOk()->json('url');

        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('https://www.googleapis.com/auth/gmail.readonly', $query['scope']);
        $this->assertSame('offline', $query['access_type']); // so we get a refresh token
        $this->assertSame('http://localhost:3000/backend/gmail/callback', $query['redirect_uri']);
        $this->assertSame(40, strlen($query['state']));
    }

    public function test_googles_answer_connects_the_mailbox_with_encrypted_tokens_and_starts_a_sync(): void
    {
        Queue::fake([SyncGmailMailbox::class]);
        $this->fakeGoogle();
        $state = $this->startConnecting();

        $this->get(self::CALLBACK."?state={$state}&code=one-time-code")->assertRedirect(self::SETTINGS.'?gmail=connected');

        $account = GmailAccount::sole();
        $this->assertSame('alison@gmail.test', $account->email);
        $this->assertSame($this->lawyer->id, $account->user_id);
        $this->assertSame('refresh-456', $account->refresh_token);
        // In the database itself the tokens are unreadable without the app key.
        $raw = DB::table('gmail_accounts')->first();
        $this->assertStringNotContainsString('refresh-456', $raw->refresh_token);
        $this->assertStringNotContainsString('access-123', $raw->access_token);

        Http::assertSent(fn ($request) => $request->url() === 'https://oauth2.googleapis.com/token'
            && $request['code'] === 'one-time-code'
            && $request['client_secret'] === 'test-client-secret');
        Queue::assertPushed(SyncGmailMailbox::class, fn ($job) => $job->gmailAccountId === $account->id);
        $this->assertSame(['email' => 'alison@gmail.test'], AuditLog::where('action', 'gmail.connected')->sole()->after);

        // The browser never gets the tokens.
        $this->getJson('/api/gmail')
            ->assertJsonPath('account.email', 'alison@gmail.test')
            ->assertJsonMissingPath('account.access_token')
            ->assertDontSee('refresh-456');
    }

    public function test_a_callback_without_our_state_is_refused(): void
    {
        $this->fakeGoogle();
        $this->startConnecting();

        // Someone else's link (a "login CSRF"): their code, a state we never issued.
        $this->get(self::CALLBACK.'?state=forged&code=attackers-code')->assertRedirect(self::SETTINGS.'?gmail=expired');

        $this->assertSame(0, GmailAccount::count());
        Http::assertNothingSent();
    }

    public function test_a_state_works_only_once_and_only_for_ten_minutes(): void
    {
        Queue::fake([SyncGmailMailbox::class]);
        $this->fakeGoogle();

        $state = $this->startConnecting();
        $this->get(self::CALLBACK."?state={$state}&code=c1")->assertRedirect(self::SETTINGS.'?gmail=connected');
        $this->get(self::CALLBACK."?state={$state}&code=c2")->assertRedirect(self::SETTINGS.'?gmail=expired');

        $state = $this->startConnecting();
        $this->travel(GmailConnectionController::STATE_MINUTES + 1)->minutes();
        $this->get(self::CALLBACK."?state={$state}&code=c3")->assertRedirect(self::SETTINGS.'?gmail=expired');
    }

    public function test_cancelling_on_googles_page_connects_nothing(): void
    {
        $state = $this->startConnecting();

        $this->get(self::CALLBACK."?state={$state}&error=access_denied")->assertRedirect(self::SETTINGS.'?gmail=denied');

        $this->assertSame(0, GmailAccount::count());
    }

    public function test_unticking_the_gmail_permission_connects_nothing_and_hands_the_token_back(): void
    {
        $this->fakeGoogle(scope: 'openid');
        $state = $this->startConnecting();

        $this->get(self::CALLBACK."?state={$state}&code=c")->assertRedirect(self::SETTINGS.'?gmail=permission');

        $this->assertSame(0, GmailAccount::count());
        Http::assertSent(fn ($request) => $request->url() === 'https://oauth2.googleapis.com/revoke' && $request['token'] === 'access-123');
    }

    public function test_the_callback_needs_a_logged_in_member(): void
    {
        auth()->logout();

        $this->get(self::CALLBACK.'?state=x&code=y')->assertRedirect('http://localhost:3000/login');
    }

    public function test_disconnecting_deletes_the_tokens_and_unfiled_emails_but_keeps_filed_ones(): void
    {
        $account = $this->connectedAccount();
        $matter = Matter::factory()->for($this->lawyer->currentFirm)->create();
        $filed = $this->thread($account, 'thread-filed', $matter, EmailFilingStatus::Filed);
        $suggested = $this->thread($account, 'thread-suggested', $matter, EmailFilingStatus::Suggested);
        Http::fake(['oauth2.googleapis.com/revoke' => Http::response()]);

        $this->deleteJson('/api/gmail')->assertNoContent();

        $this->assertSame(0, GmailAccount::count());
        Http::assertSent(fn ($request) => $request->url() === 'https://oauth2.googleapis.com/revoke' && $request['token'] === 'refresh-456');
        $this->assertModelExists($filed); // part of the case file
        $this->assertNull($filed->fresh()->gmail_account_id);
        $this->assertModelMissing($suggested);
        $this->assertSame(1, EmailFiling::count());
        $this->assertSame(1, AuditLog::where('action', 'gmail.disconnected')->sole()->metadata['unfiled_threads_deleted']);
    }

    public function test_members_only_see_and_disconnect_their_own_mailbox(): void
    {
        $this->connectedAccount();
        $colleague = $this->member(Role::Paralegal, $this->lawyer->currentFirm);
        $this->actingAs($colleague);

        $this->getJson('/api/gmail')->assertOk()->assertJsonPath('account', null);
        $this->deleteJson('/api/gmail')->assertNoContent();

        $this->assertSame(1, GmailAccount::withoutGlobalScopes()->count());
    }

    public function test_sync_now_queues_a_sync_unless_google_access_was_lost(): void
    {
        Queue::fake([SyncGmailMailbox::class]);
        $this->postJson('/api/gmail/sync')->assertNotFound();

        $account = $this->connectedAccount();
        $this->postJson('/api/gmail/sync')->assertAccepted();
        Queue::assertPushed(SyncGmailMailbox::class, 1);

        $account->forceFill(['needs_reconnect_at' => now()])->save();
        $this->postJson('/api/gmail/sync')->assertConflict();
        Queue::assertPushed(SyncGmailMailbox::class, 1);
    }

    public function test_without_a_google_client_gmail_is_unavailable(): void
    {
        config(['services.google.client_id' => null]);

        $this->getJson('/api/gmail')->assertJsonPath('available', false);
        $this->postJson('/api/gmail/connect')->assertServiceUnavailable();
    }

    private function connectedAccount(): GmailAccount
    {
        $account = new GmailAccount;
        $account->forceFill([
            'firm_id' => $this->lawyer->current_firm_id,
            'user_id' => $this->lawyer->id,
            'email' => 'alison@gmail.test',
            'access_token' => 'access-123',
            'refresh_token' => 'refresh-456',
            'token_expires_at' => now()->addHour(),
        ])->save();

        return $account;
    }

    private function thread(GmailAccount $account, string $gmailId, Matter $matter, EmailFilingStatus $status): EmailThread
    {
        $thread = new EmailThread;
        $thread->forceFill([
            'firm_id' => $account->firm_id,
            'owner_user_id' => $account->user_id,
            'gmail_account_id' => $account->id,
            'mailbox' => $account->email,
            'gmail_thread_id' => $gmailId,
            'subject' => 'Re: the hearing',
            'last_message_at' => now(),
        ])->save();
        (new EmailFiling)->forceFill(['firm_id' => $account->firm_id, 'matter_id' => $matter->id, 'email_thread_id' => $thread->id, 'status' => $status])->save();

        return $thread;
    }
}
