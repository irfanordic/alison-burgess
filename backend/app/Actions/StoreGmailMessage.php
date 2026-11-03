<?php

namespace App\Actions;

use App\Enums\EmailFilingStatus;
use App\Models\EmailFiling;
use App\Models\EmailMessage;
use App\Models\EmailThread;
use App\Models\GmailAccount;
use App\Support\Gmail\GmailMessage;
use Illuminate\Support\Facades\DB;

/**
 * Saves one Gmail message (and its thread, the first time) for a connected
 * mailbox, and suggests the thread for the matters of the people on it.
 *
 * Shared by the sync and by filing a thread by hand. Works without a logged-in
 * user (queue jobs), so every query names the firm.
 */
class StoreGmailMessage
{
    /**
     * @param  array<string, list<int>>  $mattersByAddress  lower-case email => open matter ids to suggest for
     */
    public function handle(GmailAccount $account, GmailMessage $message, array $mattersByAddress = []): EmailThread
    {
        return DB::transaction(function () use ($account, $message, $mattersByAddress) {
            $key = ['firm_id' => $account->firm_id, 'mailbox' => $account->email, 'gmail_thread_id' => $message->threadId];
            $thread = EmailThread::withoutGlobalScopes()->where($key)->first() ?? (new EmailThread)->forceFill($key);

            // A conversation is named after its first email ("Mom’s will", not "Re: Mom’s will").
            // Gmail hands us the newest first, so an older message can arrive later and take over the name.
            $earliest = $thread->exists
                ? EmailMessage::withoutGlobalScopes()->where('email_thread_id', $thread->id)->min('sent_at')
                : null;
            $isOldest = $earliest === null || $message->sentAt->lt($earliest);

            $thread->forceFill([
                'owner_user_id' => $account->user_id,
                'gmail_account_id' => $account->id,
                'subject' => $isOldest ? $message->subject : $thread->subject,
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
                ->flatMap(fn (string $address) => $mattersByAddress[$address] ?? [])
                ->unique();

            foreach ($matterIds as $matterId) {
                $filingKey = ['matter_id' => $matterId, 'email_thread_id' => $thread->id];

                // Only ever adds: a thread already filed or dismissed on this matter stays that way.
                if (! EmailFiling::withoutGlobalScopes()->where($filingKey)->exists()) {
                    (new EmailFiling)->forceFill([...$filingKey, 'firm_id' => $account->firm_id, 'status' => EmailFilingStatus::Suggested])->save();
                }
            }

            return $thread;
        });
    }

    /**
     * Gmail ids of the messages already stored from this mailbox, as a set (id => true).
     *
     * @return array<string, true>
     */
    public static function knownIds(GmailAccount $account): array
    {
        return EmailMessage::withoutGlobalScopes()
            ->whereHas('thread', fn ($thread) => $thread->withoutGlobalScopes()
                ->where('firm_id', $account->firm_id)
                ->where('mailbox', $account->email))
            ->pluck('gmail_message_id')
            ->mapWithKeys(fn (string $id) => [$id => true])
            ->all();
    }
}
