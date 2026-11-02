<?php

namespace App\Actions;

use App\Enums\EmailFilingStatus;
use App\Exceptions\GmailAccessRevoked;
use App\Models\EmailFiling;
use App\Models\EmailMessage;
use App\Models\EmailThread;
use App\Models\GmailAccount;
use App\Models\Matter;
use App\Support\Audit;
use App\Support\Gmail\Gmail;
use App\Support\Gmail\GmailMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Brings in new emails with the people on the firm's open matters, and suggests
 * each thread for the matters those people are on.
 *
 * Privacy by design: we ask Gmail only for messages to, from or copied to
 * those addresses ("{from:a to:a cc:a …}"), so the rest of the mailbox is never
 * downloaded, not even its subject lines.
 *
 * Runs in a queue job with no logged-in user, so every query names the firm.
 */
class SyncGmailAccount
{
    /** A safety limit per run; the next run (15 minutes later) carries on. */
    public const MAX_MESSAGES_PER_SEARCH = 500;

    /** Gmail searches have a length limit, so we ask about this many addresses at a time. */
    private const ADDRESSES_PER_SEARCH = 20;

    public function __construct(private Gmail $gmail) {}

    /** @return int how many new emails were stored */
    public function handle(GmailAccount $account): int
    {
        if ($account->needsReconnect()) {
            return 0;
        }

        $startedAt = CarbonImmutable::now();
        $accessToken = $this->accessToken($account);
        if ($accessToken === null) {
            return 0;
        }

        $mattersByAddress = $this->mattersByAddress($account);

        // Look back a little before the last run: an email can land in Gmail with a
        // timestamp slightly earlier than the moment it became visible to us.
        $since = ($account->last_synced_at ?? $startedAt->subDays((int) config('services.gmail.first_sync_days')))->subHour();

        $known = EmailMessage::withoutGlobalScopes()
            ->whereHas('thread', fn ($thread) => $thread->withoutGlobalScopes()
                ->where('firm_id', $account->firm_id)
                ->where('mailbox', $account->email))
            ->pluck('gmail_message_id')
            ->flip();

        $stored = 0;
        foreach ($mattersByAddress->keys()->chunk(self::ADDRESSES_PER_SEARCH) as $addresses) {
            $terms = $addresses->flatMap(fn (string $address) => ["from:{$address}", "to:{$address}", "cc:{$address}"])->implode(' ');
            $query = "after:{$since->getTimestamp()} {{$terms}}";

            foreach ($this->gmail->searchMessageIds($accessToken, $query, self::MAX_MESSAGES_PER_SEARCH) as $messageId) {
                if ($known->has($messageId)) {
                    continue; // already stored, or matched an earlier batch of addresses
                }
                $known->put($messageId, true);

                $this->store($account, $this->gmail->message($accessToken, $messageId), $mattersByAddress);
                $stored++;
            }
        }

        $account->forceFill(['last_synced_at' => $startedAt])->save();

        return $stored;
    }

    /**
     * A working access token, renewing it if it has expired. Null when Google no
     * longer accepts us: the account is then marked "needs reconnecting".
     */
    private function accessToken(GmailAccount $account): ?string
    {
        if ($account->token_expires_at->isFuture()) {
            return $account->access_token;
        }

        try {
            $tokens = $this->gmail->refresh($account->refresh_token);
        } catch (GmailAccessRevoked) {
            DB::transaction(function () use ($account) {
                $account->forceFill(['needs_reconnect_at' => now()])->save();
                Audit::record('gmail.access_lost', $account, metadata: ['email' => $account->email], actor: $account->user, firmId: $account->firm_id);
            });

            return null;
        }

        $account->forceFill([
            'access_token' => $tokens->accessToken,
            'token_expires_at' => $tokens->expiresAt,
            // Google sometimes hands out a new refresh token; the old one then stops working.
            'refresh_token' => $tokens->refreshToken ?? $account->refresh_token,
        ])->save();

        return $tokens->accessToken;
    }

    /**
     * Email address (lower-case) => ids of the open matters that person is on.
     * Addresses that could change the meaning of a Gmail search (spaces, braces,
     * quotes) are skipped rather than trusted.
     *
     * @return Collection<string, list<int>>
     */
    private function mattersByAddress(GmailAccount $account): Collection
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
            ->map(fn (Collection $rows) => $rows->pluck('matter_id')->map(fn ($id) => (int) $id)->unique()->values()->all());
    }

    /** @param  Collection<string, list<int>>  $mattersByAddress */
    private function store(GmailAccount $account, GmailMessage $message, Collection $mattersByAddress): void
    {
        DB::transaction(function () use ($account, $message, $mattersByAddress) {
            $key = ['firm_id' => $account->firm_id, 'mailbox' => $account->email, 'gmail_thread_id' => $message->threadId];
            $thread = EmailThread::withoutGlobalScopes()->where($key)->first() ?? (new EmailThread)->forceFill($key);
            $thread->forceFill([
                'owner_user_id' => $account->user_id,
                'gmail_account_id' => $account->id,
                'subject' => $thread->subject ?? $message->subject, // the conversation keeps its first subject
                'last_message_at' => $thread->last_message_at?->max($message->sentAt) ?? $message->sentAt,
            ])->save();

            (new EmailMessage)->forceFill([
                'firm_id' => $account->firm_id,
                'email_thread_id' => $thread->id,
                'gmail_message_id' => $message->id,
                'from_name' => $message->from['name'],
                'from_email' => $message->from['email'],
                'to' => $message->to,
                'cc' => $message->cc,
                'subject' => $message->subject,
                'sent_at' => $message->sentAt,
                'snippet' => $message->snippet,
                'body_text' => $message->bodyText,
                'attachments' => $message->attachments,
            ])->save();

            $matterIds = collect($message->addresses())
                ->flatMap(fn (string $address) => $mattersByAddress->get($address, []))
                ->unique();

            foreach ($matterIds as $matterId) {
                $key = ['matter_id' => $matterId, 'email_thread_id' => $thread->id];

                // Only ever adds: a thread already filed or dismissed on this matter stays that way.
                if (! EmailFiling::withoutGlobalScopes()->where($key)->exists()) {
                    (new EmailFiling)->forceFill([...$key, 'firm_id' => $account->firm_id, 'status' => EmailFilingStatus::Suggested])->save();
                }
            }
        });
    }
}
