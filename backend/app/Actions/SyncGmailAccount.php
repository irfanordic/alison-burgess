<?php

namespace App\Actions;

use App\Enums\EmailFilingStatus;
use App\Models\EmailThread;
use App\Models\GmailAccount;
use App\Models\Matter;
use App\Support\Gmail\Gmail;
use App\Support\Gmail\GmailAccessToken;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Brings in new emails with the people on the firm's open matters, and suggests
 * each thread for the matters those people are on.
 *
 * Privacy by design: we ask Gmail only for messages to, from or copied to
 * those addresses ("{from:a to:a cc:a …}"), so the rest of the mailbox is never
 * downloaded, not even its subject lines. The one addition: new replies in
 * conversations already on a matter, even if nobody on the matter is on them.
 *
 * Runs in a queue job with no logged-in user, so every query names the firm.
 */
class SyncGmailAccount
{
    /** A safety limit per run; the next run (15 minutes later) carries on. */
    public const MAX_MESSAGES_PER_SEARCH = 500;

    /** Conversations on a matter are checked for new replies while they're this recent. */
    public const FOLLOW_THREADS_FOR_DAYS = 60;

    /** Gmail searches have a length limit, so we ask about this many addresses at a time. */
    private const ADDRESSES_PER_SEARCH = 20;

    public function __construct(
        private Gmail $gmail,
        private GmailAccessToken $accessTokens,
        private StoreGmailMessage $store,
    ) {}

    /** @return int how many new emails were stored */
    public function handle(GmailAccount $account): int
    {
        $startedAt = CarbonImmutable::now();
        $accessToken = $this->accessTokens->for($account);
        if ($accessToken === null) {
            return 0;
        }

        $mattersByAddress = $this->mattersByAddress($account);
        $known = StoreGmailMessage::knownIds($account);

        // Look back a little before the last run: an email can land in Gmail with a
        // timestamp slightly earlier than the moment it became visible to us.
        $since = ($account->last_synced_at ?? $startedAt->subDays((int) config('services.gmail.first_sync_days')))->subHour();

        $newIds = [];
        foreach (array_chunk(array_keys($mattersByAddress), self::ADDRESSES_PER_SEARCH) as $addresses) {
            $terms = implode(' ', array_merge(...array_map(fn (string $address) => ["from:{$address}", "to:{$address}", "cc:{$address}"], $addresses)));
            array_push($newIds, ...$this->gmail->searchMessageIds($accessToken, "after:{$since->getTimestamp()} {{$terms}}", self::MAX_MESSAGES_PER_SEARCH));
        }

        // Replies in conversations already on a matter: Gmail can't search by
        // conversation, so we ask for each recent one's list of messages.
        foreach ($this->followedThreads($account) as $gmailThreadId) {
            array_push($newIds, ...$this->gmail->threadMessageIds($accessToken, $gmailThreadId));
        }

        $stored = 0;
        foreach ($newIds as $messageId) {
            if (isset($known[$messageId])) {
                continue; // already stored, or found twice in this run
            }
            $known[$messageId] = true;

            $this->store->handle($account, $this->gmail->message($accessToken, $messageId), $mattersByAddress);
            $stored++;
        }

        $account->forceFill(['last_synced_at' => $startedAt])->save();

        return $stored;
    }

    /**
     * Email address (lower-case) => ids of the open matters that person is on.
     * Addresses that could change the meaning of a Gmail search (spaces, braces,
     * quotes) are skipped rather than trusted.
     *
     * @return array<string, list<int>>
     */
    private function mattersByAddress(GmailAccount $account): array
    {
        return DB::table('matter_participants')
            ->join('contacts', 'contacts.id', '=', 'matter_participants.contact_id')
            ->join('matters', 'matters.id', '=', 'matter_participants.matter_id')
            ->where('matter_participants.firm_id', $account->firm_id)
            ->where('matters.firm_id', $account->firm_id)
            ->where('matters.status', Matter::STATUS_OPEN)
            ->whereNull('contacts.archived_at')
            ->whereNotNull('contacts.email')
            ->selectRaw('lower(contacts.email) as email, matter_participants.matter_id')
            ->distinct()
            ->get()
            ->filter(fn ($row) => preg_match('/^[^\s{}()"\']+@[^\s{}()"\']+$/', $row->email) === 1 && $row->email !== $account->email)
            ->groupBy('email')
            ->map(fn ($rows) => $rows->pluck('matter_id')->map(fn ($id) => (int) $id)->unique()->values()->all())
            ->all();
    }

    /**
     * Gmail ids of this mailbox's conversations that are filed on a matter and
     * still active.
     *
     * @return list<string>
     */
    private function followedThreads(GmailAccount $account): array
    {
        return EmailThread::withoutGlobalScopes()
            ->where('firm_id', $account->firm_id)
            ->where('mailbox', $account->email)
            ->where('last_message_at', '>=', now()->subDays(self::FOLLOW_THREADS_FOR_DAYS))
            ->whereHas('filings', fn ($filing) => $filing->withoutGlobalScopes()->where('status', EmailFilingStatus::Filed))
            ->pluck('gmail_thread_id')
            ->all();
    }
}
