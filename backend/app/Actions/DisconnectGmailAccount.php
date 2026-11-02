<?php

namespace App\Actions;

use App\Enums\EmailFilingStatus;
use App\Models\EmailFiling;
use App\Models\EmailThread;
use App\Models\GmailAccount;
use App\Support\Audit;
use App\Support\Gmail\Gmail;
use Illuminate\Support\Facades\DB;

/**
 * Removes a connected mailbox (PRD F8: "disconnecting removes stored tokens immediately").
 *
 * What stays and what goes:
 * - the tokens: deleted, and cancelled at Google too;
 * - threads filed on a matter: kept, they're part of the case file;
 * - everything else we stored from this mailbox (unconfirmed suggestions and
 *   their emails): deleted. Nobody confirmed they belong to a client, so we
 *   have no reason to keep them.
 */
class DisconnectGmailAccount
{
    public function __construct(private Gmail $gmail) {}

    public function handle(GmailAccount $account): void
    {
        $refreshToken = $account->refresh_token;

        DB::transaction(function () use ($account) {
            $threads = EmailThread::withoutGlobalScopes()->where('gmail_account_id', $account->id);

            EmailFiling::withoutGlobalScopes()
                ->whereIn('email_thread_id', (clone $threads)->select('id'))
                ->where('status', EmailFilingStatus::Suggested)
                ->delete();

            // Messages and remaining filings go with the thread (cascade in the migration).
            $deleted = (clone $threads)
                ->whereDoesntHave('filings', fn ($filing) => $filing->withoutGlobalScopes()->where('status', EmailFilingStatus::Filed))
                ->delete();

            Audit::record('gmail.disconnected', $account,
                before: ['email' => $account->email],
                metadata: ['unfiled_threads_deleted' => $deleted],
                firmId: $account->firm_id);

            $account->delete();
        });

        // After the commit: a slow or failing call to Google must not keep the tokens alive here.
        $this->gmail->revoke($refreshToken);
    }
}
