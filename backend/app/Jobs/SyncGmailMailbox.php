<?php

namespace App\Jobs;

use App\Actions\SyncGmailAccount;
use App\Models\GmailAccount;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Syncs one connected mailbox in the background. Talking to Google can take a
 * while, and nobody should wait for it with a spinning button.
 *
 * ShouldBeUnique: if a sync for this mailbox is already waiting in the queue, a
 * second "Sync now" click doesn't add another one, so two syncs never race to
 * store the same email.
 */
class SyncGmailMailbox implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    /** The "unique" lock lasts at most this long, in case a worker dies mid-sync. */
    public int $uniqueFor = 600;

    public function __construct(public int $gmailAccountId) {}

    public function uniqueId(): string
    {
        return (string) $this->gmailAccountId;
    }

    public function handle(SyncGmailAccount $sync): void
    {
        // No logged-in user in a queue worker, so the tenant scope is lifted and the
        // account itself says which firm we're working for.
        $account = GmailAccount::withoutGlobalScopes()->with('user')->find($this->gmailAccountId);

        // Disconnected since the job was queued: nothing to do.
        if ($account === null) {
            return;
        }

        $sync->handle($account);
    }

    /** IDs only in the log: never email addresses or subjects (PRD §10). */
    public function failed(?Throwable $exception): void
    {
        Log::error('Gmail sync failed after all retries', [
            'gmail_account_id' => $this->gmailAccountId,
            'error' => $exception ? $exception::class : null,
        ]);
    }
}
