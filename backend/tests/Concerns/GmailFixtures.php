<?php

namespace Tests\Concerns;

use App\Models\GmailAccount;
use App\Models\User;

/** Shared test data for the Gmail tests: a connected account and messages in Gmail's API format. */
trait GmailFixtures
{
    protected const GMAIL_API = 'gmail.googleapis.com/gmail/v1/users/me';

    /** @param  array<string, mixed>  $attributes */
    protected function gmailAccount(User $user, array $attributes = []): GmailAccount
    {
        $account = new GmailAccount;
        $account->forceFill([
            'firm_id' => $user->current_firm_id,
            'user_id' => $user->id,
            'email' => 'alison@gmail.test',
            'access_token' => 'access-123',
            'refresh_token' => 'refresh-456',
            'token_expires_at' => now()->addHour(),
            ...$attributes,
        ])->save();

        return $account;
    }

    /**
     * A message as Gmail's API returns it.
     *
     * @param  list<array{filename: string, attachment_id: string, size: int, mime_type?: string}>  $attachments
     * @return array<string, mixed>
     */
    protected function gmailApiMessage(string $id, string $threadId, string $from, string $to, string $subject = 'Mom’s hearing', int $hoursAgo = 2, array $attachments = []): array
    {
        return [
            'id' => $id,
            'threadId' => $threadId,
            'internalDate' => (string) (now()->subHours($hoursAgo)->getTimestamp() * 1000),
            'snippet' => "Preview of {$id}",
            'payload' => [
                'mimeType' => 'multipart/mixed',
                'headers' => [
                    ['name' => 'From', 'value' => $from],
                    ['name' => 'To', 'value' => $to],
                    ['name' => 'Subject', 'value' => $subject],
                ],
                'parts' => [
                    ['mimeType' => 'text/plain', 'body' => ['data' => rtrim(strtr(base64_encode("Body of {$id}"), '+/', '-_'), '=')]],
                    ...array_map(fn (array $attachment) => [
                        'mimeType' => $attachment['mime_type'] ?? 'application/pdf',
                        'filename' => $attachment['filename'],
                        'body' => ['attachmentId' => $attachment['attachment_id'], 'size' => $attachment['size']],
                    ], $attachments),
                ],
            ],
        ];
    }
}
