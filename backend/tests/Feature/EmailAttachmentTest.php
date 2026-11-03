<?php

namespace Tests\Feature;

use App\Enums\EmailFilingStatus;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\EmailFiling;
use App\Models\EmailMessage;
use App\Models\EmailThread;
use App\Models\GmailAccount;
use App\Models\Matter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\GmailFixtures;
use Tests\TestCase;

class EmailAttachmentTest extends TestCase
{
    use GmailFixtures, RefreshDatabase;

    private const ATTACHMENT_URL = 'gmail.googleapis.com/gmail/v1/users/me/messages/gm-1/attachments/att-1';

    private User $lawyer;

    private Matter $matter;

    private GmailAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->lawyer = $this->member(Role::Lawyer);
        $this->matter = Matter::factory()->for($this->lawyer->currentFirm)->create();
        $this->account = $this->gmailAccount($this->lawyer);
    }

    /** Dr. Patel's email with the certificate attached, from the lawyer's mailbox, on the matter. */
    private function filing(EmailFilingStatus $status = EmailFilingStatus::Filed, int $size = 2048): EmailFiling
    {
        $thread = new EmailThread;
        $thread->forceFill([
            'firm_id' => $this->matter->firm_id,
            'owner_user_id' => $this->lawyer->id,
            'gmail_account_id' => $this->account->id,
            'mailbox' => $this->account->email,
            'gmail_thread_id' => 'gt-1',
            'subject' => 'Medical certificate',
            'last_message_at' => now(),
        ])->save();

        (new EmailMessage)->forceFill([
            'firm_id' => $thread->firm_id,
            'email_thread_id' => $thread->id,
            'gmail_message_id' => 'gm-1',
            'from_name' => 'Dr. Priya Patel',
            'from_email' => 'dr.patel@example.test',
            'to' => [], 'cc' => [],
            'subject' => 'Medical certificate',
            'sent_at' => now(),
            'snippet' => 'Attached.',
            'body_text' => 'Attached.',
            'attachments' => [['attachment_id' => 'att-1', 'filename' => 'MPC400-Elena-Rivera.pdf', 'mime_type' => 'application/pdf', 'size' => $size]],
        ])->save();

        $filing = new EmailFiling;
        $filing->forceFill(['firm_id' => $thread->firm_id, 'matter_id' => $this->matter->id, 'email_thread_id' => $thread->id, 'status' => $status])->save();

        return $filing;
    }

    private function fakeAttachment(string $bytes): void
    {
        Http::fake([self::ATTACHMENT_URL => Http::response(['size' => strlen($bytes), 'data' => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=')])]);
    }

    private function save(EmailFiling $filing, array $fields = []): TestResponse
    {
        $messageId = EmailMessage::withoutGlobalScopes()->where('email_thread_id', $filing->email_thread_id)->value('id');

        return $this->postJson("/api/email-filings/{$filing->id}/attachments", ['message_id' => $messageId, 'index' => 0, ...$fields]);
    }

    public function test_anyone_in_the_firm_can_save_a_filed_emails_attachment_as_a_document(): void
    {
        Storage::fake('documents');
        $pdf = (string) file_get_contents(base_path('tests/fixtures/medical-certificate.pdf'));
        $this->fakeAttachment($pdf);
        $filing = $this->filing();
        $paralegal = $this->member(Role::Paralegal, $this->lawyer->currentFirm);
        $this->actingAs($paralegal);

        $this->save($filing, ['folder' => 'Medical'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'MPC400-Elena-Rivera')
            ->assertJsonPath('data.folder', 'Medical')
            ->assertJsonPath('data.versions.0.original_name', 'MPC400-Elena-Rivera.pdf')
            ->assertJsonPath('data.versions.0.uploaded_by', $paralegal->name);

        // Fetched with the token of the mailbox it came from.
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer access-123'));
        $version = DocumentVersion::sole();
        Storage::disk('documents')->assertExists($version->path);
        $this->assertSame(hash('sha256', $pdf), $version->sha256);
        $this->assertSame($this->matter->id, Document::sole()->matter_id);

        $log = AuditLog::where('action', 'document.uploaded')->sole();
        $this->assertSame($paralegal->id, $log->user_id);
        $this->assertSame('email', $log->metadata['source']);
        $this->assertSame($filing->id, $log->metadata['email_filing_id']);
    }

    public function test_the_type_is_checked_from_the_contents_just_like_an_upload(): void
    {
        Storage::fake('documents');
        $this->fakeAttachment('<html><script>alert(1)</script></html>'); // "a PDF" that is really a web page
        $this->actingAs($this->lawyer);

        $this->save($this->filing())->assertJsonValidationErrors('file');

        $this->assertSame(0, Document::count());
        $this->assertEmpty(Storage::disk('documents')->allFiles());
    }

    public function test_only_filed_emails_and_their_own_attachments(): void
    {
        $suggestion = $this->filing(EmailFilingStatus::Suggested);

        $this->actingAs($this->lawyer);
        $this->save($suggestion)->assertConflict()->assertJsonPath('message', 'File the email on the matter first.');
        $this->postJson("/api/email-filings/{$suggestion->id}/attachments", ['message_id' => 999999, 'index' => 0])->assertConflict();

        $suggestion->forceFill(['status' => EmailFilingStatus::Filed])->save();
        $this->save($suggestion, ['index' => 1])->assertNotFound(); // no second attachment
        $this->postJson("/api/email-filings/{$suggestion->id}/attachments", ['message_id' => 999999, 'index' => 0])->assertNotFound();

        $this->actingAs($this->member(Role::Owner)); // another firm
        $this->save($suggestion)->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_a_disconnected_mailbox_cant_hand_over_attachments(): void
    {
        $filing = $this->filing();
        EmailThread::withoutGlobalScopes()->update(['gmail_account_id' => null]); // what disconnecting leaves behind
        $this->actingAs($this->lawyer);

        $this->save($filing)->assertConflict();

        Http::assertNothingSent();
    }

    public function test_attachments_over_50_mb_are_refused_before_downloading(): void
    {
        $filing = $this->filing(size: 50 * 1024 * 1024 + 1);
        $this->actingAs($this->lawyer);

        $this->save($filing)->assertUnprocessable();

        Http::assertNothingSent();
    }
}
