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
use Tests\TestCase;

class EmailFilingTest extends TestCase
{
    use RefreshDatabase;

    private User $lawyer;

    private Matter $matter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lawyer = $this->member(Role::Lawyer);
        $this->matter = Matter::factory()->for($this->lawyer->currentFirm)->create();
    }

    /** A thread from the lawyer's mailbox, with two messages, on $this->matter. */
    private function filing(EmailFilingStatus $status = EmailFilingStatus::Suggested, string $subject = 'Mom’s hearing', int $hoursAgo = 2): EmailFiling
    {
        $thread = new EmailThread;
        $thread->forceFill([
            'firm_id' => $this->matter->firm_id,
            'owner_user_id' => $this->lawyer->id,
            'mailbox' => 'alison@gmail.test',
            'gmail_thread_id' => 'thread-'.$subject,
            'subject' => $subject,
            'last_message_at' => now()->subHours($hoursAgo),
        ])->save();

        foreach (['Can we talk before the hearing?', 'Yes, call me at 3.'] as $i => $body) {
            (new EmailMessage)->forceFill([
                'firm_id' => $thread->firm_id,
                'email_thread_id' => $thread->id,
                'gmail_message_id' => "{$thread->id}-{$i}",
                'from_name' => $i === 0 ? 'Maria Rivera' : null,
                'from_email' => $i === 0 ? 'maria.rivera@example.test' : 'alison@gmail.test',
                'to' => [], 'cc' => [],
                'subject' => $subject,
                'sent_at' => now()->subHours($hoursAgo + 1 - $i),
                'snippet' => $body,
                'body_text' => $body,
                'attachments' => $i === 0 ? [['attachment_id' => 'a1', 'filename' => 'meds.pdf', 'mime_type' => 'application/pdf', 'size' => 2048]] : [],
            ])->save();
        }

        $filing = new EmailFiling;
        $filing->forceFill(['firm_id' => $this->matter->firm_id, 'matter_id' => $this->matter->id, 'email_thread_id' => $thread->id, 'status' => $status])->save();

        return $filing;
    }

    public function test_a_suggestion_is_private_to_the_mailbox_owner_until_they_file_it(): void
    {
        $filing = $this->filing();
        $colleague = $this->member(Role::Paralegal, $this->lawyer->currentFirm);

        $this->actingAs($colleague);
        $this->getJson("/api/matters/{$this->matter->id}/emails")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/email-filings/{$filing->id}")->assertNotFound();
        $this->postJson("/api/email-filings/{$filing->id}/file")->assertNotFound();

        $this->actingAs($this->lawyer);
        $this->getJson("/api/matters/{$this->matter->id}/emails")
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'suggested')
            ->assertJsonPath('data.0.thread.message_count', 2)
            ->assertJsonPath('data.0.thread.snippet', 'Yes, call me at 3.') // the latest message
            ->assertJsonMissingPath('data.0.messages'); // bodies only when one thread is opened
        $this->postJson("/api/email-filings/{$filing->id}/file")
            ->assertOk()
            ->assertJsonPath('data.status', 'filed')
            ->assertJsonPath('data.decided_by', $this->lawyer->name);

        // Now it's part of the case file: the whole firm can read it.
        $this->actingAs($colleague);
        $this->getJson("/api/email-filings/{$filing->id}")
            ->assertOk()
            ->assertJsonPath('data.messages.0.from_name', 'Maria Rivera')
            ->assertJsonPath('data.messages.0.body_text', 'Can we talk before the hearing?')
            ->assertJsonPath('data.messages.0.attachments.0.filename', 'meds.pdf')
            ->assertJsonPath('data.messages.1.body_text', 'Yes, call me at 3.');

        $log = AuditLog::where('action', 'email.filed')->sole();
        $this->assertSame([$this->lawyer->id, $this->matter->id, $filing->id], [$log->user_id, $log->subject_id, $log->metadata['email_filing_id']]);
    }

    public function test_not_related_hides_the_thread_from_the_matter_for_good(): void
    {
        $filing = $this->filing();
        $this->actingAs($this->lawyer);

        $this->postJson("/api/email-filings/{$filing->id}/dismiss")->assertOk()->assertJsonPath('data.status', 'dismissed');

        $this->getJson("/api/matters/{$this->matter->id}/emails")->assertJsonCount(0, 'data');
        $this->postJson("/api/email-filings/{$filing->id}/file")->assertNotFound();
        $this->assertSame(1, AuditLog::where('action', 'email.dismissed')->count());
    }

    public function test_a_filed_thread_can_be_unfiled_by_anyone_in_the_firm(): void
    {
        $filing = $this->filing(EmailFilingStatus::Filed);
        $colleague = $this->member(Role::Paralegal, $this->lawyer->currentFirm);
        $this->actingAs($colleague); // filed means shared: not only the mailbox owner can take it off

        $this->postJson("/api/email-filings/{$filing->id}/unfile")
            ->assertOk()
            ->assertJsonPath('data.status', 'dismissed')
            ->assertJsonPath('data.decided_by', $colleague->name);

        $this->getJson("/api/matters/{$this->matter->id}/emails")->assertJsonCount(0, 'data');
        $log = AuditLog::where('action', 'email.unfiled')->sole();
        $this->assertSame([$colleague->id, $this->matter->id, $filing->id], [$log->user_id, $log->subject_id, $log->metadata['email_filing_id']]);
    }

    public function test_only_filed_threads_can_be_unfiled(): void
    {
        $suggestion = $this->filing();
        $this->actingAs($this->lawyer);

        $this->postJson("/api/email-filings/{$suggestion->id}/unfile")->assertConflict();
        $this->assertSame(EmailFilingStatus::Suggested, $suggestion->fresh()->status);

        // Someone else's suggestion isn't even visible to a colleague.
        $this->actingAs($this->member(Role::Paralegal, $this->lawyer->currentFirm));
        $this->postJson("/api/email-filings/{$suggestion->id}/unfile")->assertNotFound();

        // And another firm's filed thread is invisible too.
        $suggestion->forceFill(['status' => EmailFilingStatus::Filed])->save();
        $this->actingAs($this->member(Role::Owner));
        $this->postJson("/api/email-filings/{$suggestion->id}/unfile")->assertNotFound();
        $this->assertSame(EmailFilingStatus::Filed, $suggestion->fresh()->status);
        $this->assertSame(0, AuditLog::withoutGlobalScopes()->where('action', 'email.unfiled')->count());
    }

    public function test_a_filed_thread_cant_be_decided_again(): void
    {
        $filing = $this->filing(EmailFilingStatus::Filed);
        $this->actingAs($this->lawyer);

        $this->postJson("/api/email-filings/{$filing->id}/dismiss")->assertConflict();

        $this->assertSame(EmailFilingStatus::Filed, $filing->fresh()->status);
    }

    public function test_the_matter_lists_its_emails_newest_conversation_first(): void
    {
        $older = $this->filing(EmailFilingStatus::Filed, 'Engagement letter', hoursAgo: 48);
        $newer = $this->filing(EmailFilingStatus::Filed, 'Hearing date', hoursAgo: 1);
        $this->actingAs($this->lawyer);

        $this->getJson("/api/matters/{$this->matter->id}/emails")
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.1.id', $older->id);
    }

    public function test_another_firms_emails_are_invisible(): void
    {
        $filing = $this->filing(EmailFilingStatus::Filed);
        $this->actingAs($this->member(Role::Owner));

        $this->getJson("/api/matters/{$this->matter->id}/emails")->assertNotFound();
        $this->getJson("/api/email-filings/{$filing->id}")->assertNotFound();
        $this->postJson("/api/email-filings/{$filing->id}/dismiss")->assertNotFound();
    }
}
