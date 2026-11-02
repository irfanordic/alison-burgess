<?php

namespace App\Support\Gmail;

use Carbon\CarbonImmutable;

/**
 * A pretend Gmail for demos and local work (GMAIL_DRIVER=fake), so the whole
 * connect → sync → file flow can be tried without a Google Cloud project.
 *
 * "Connecting" skips Google and lands straight on our callback. The mailbox
 * holds a few fictional emails from the demo contacts (DatabaseSeeder), plus
 * a newsletter that should never be picked up.
 */
class FakeGmail implements Gmail
{
    public const MAILBOX = 'demo.lawyer@gmail.test';

    public function __construct(private string $redirectUri) {}

    public function authorizationUrl(string $state): string
    {
        return $this->redirectUri.'?'.http_build_query(['code' => 'fake-code', 'state' => $state]);
    }

    public function exchangeCode(string $code): GoogleTokens
    {
        return new GoogleTokens('fake-access-token', 'fake-refresh-token', CarbonImmutable::now()->addHour(), [self::SCOPE]);
    }

    public function refresh(string $refreshToken): GoogleTokens
    {
        return new GoogleTokens('fake-access-token', null, CarbonImmutable::now()->addHour(), [self::SCOPE]);
    }

    public function revoke(string $token): void {}

    public function emailAddress(string $accessToken): string
    {
        return self::MAILBOX;
    }

    /** Understands just enough of Gmail's search language: "after:<seconds>" and the addresses in it. */
    public function searchMessageIds(string $accessToken, string $query, int $limit): array
    {
        preg_match_all('/[\w.+-]+@[\w.-]+\.\w+/', $query, $matches);
        $wanted = array_map('mb_strtolower', $matches[0]);
        $after = preg_match('/after:(\d+)/', $query, $match) ? (int) $match[1] : 0;

        $ids = [];
        foreach ($this->mailbox() as $message) {
            if ($message->sentAt->getTimestamp() > $after && array_intersect($message->addresses(), $wanted) !== []) {
                $ids[] = $message->id;
            }
        }

        return array_slice($ids, 0, $limit);
    }

    public function message(string $accessToken, string $messageId): GmailMessage
    {
        return $this->mailbox()[$messageId];
    }

    /** @return array<string, GmailMessage> */
    private function mailbox(): array
    {
        $me = ['name' => 'Demo Lawyer', 'email' => self::MAILBOX];
        $maria = ['name' => 'Maria Rivera', 'email' => 'maria.rivera@example.test'];
        $patel = ['name' => 'Dr. Priya Patel', 'email' => 'dr.patel@example.test'];
        $grace = ['name' => 'Grace Okafor', 'email' => 'grace.okafor@example.test'];
        $shop = ['name' => 'Garden Shop', 'email' => 'news@garden-shop.example.test'];

        $messages = [
            $this->fake('fake-1', 'fake-thread-1', $maria, [$me], 'Mom’s doctor appointment', 52,
                "Hi,\n\nMom has her appointment with Dr. Patel on Thursday at 10. Should I bring anything for the guardianship case?\n\nMaria"),
            $this->fake('fake-2', 'fake-thread-1', $me, [$maria], 'Re: Mom’s doctor appointment', 50,
                "Hi Maria,\n\nPlease bring her medication list. Dr. Patel will need it for the medical certificate.\n\nBest regards"),
            $this->fake('fake-3', 'fake-thread-2', $patel, [$me], 'Medical certificate — Elena Rivera', 26,
                "Attached is the signed medical certificate (MPC 400) following my examination today.\n\nDr. Priya Patel",
                [['attachment_id' => 'fake-attachment-1', 'filename' => 'MPC400-Elena-Rivera.pdf', 'mime_type' => 'application/pdf', 'size' => 182_340]]),
            $this->fake('fake-4', 'fake-thread-3', $grace, [$me], 'Dad’s bank statements', 5,
                "Hello,\n\nI found three more statements from Dad’s savings account. Do you need the originals for the inventory?\n\nGrace"),
            $this->fake('fake-5', 'fake-thread-4', $shop, [$me], 'Spring bulbs are here 🌷', 3,
                'Our spring catalogue is out. This email has nothing to do with any client.'),
        ];

        return array_column(array_map(fn (GmailMessage $message) => [$message->id, $message], $messages), 1, 0);
    }

    /**
     * @param  array{name: ?string, email: string}  $from
     * @param  list<array{name: ?string, email: string}>  $to
     * @param  list<array{attachment_id: string, filename: string, mime_type: string, size: int}>  $attachments
     */
    private function fake(string $id, string $threadId, array $from, array $to, string $subject, int $hoursAgo, string $body, array $attachments = []): GmailMessage
    {
        return new GmailMessage(
            id: $id,
            threadId: $threadId,
            from: $from,
            to: $to,
            cc: [],
            subject: $subject,
            // Fixed to the hour, so every sync sees the same times.
            sentAt: CarbonImmutable::now()->startOfHour()->subHours($hoursAgo),
            snippet: mb_substr(str_replace("\n", ' ', $body), 0, 120),
            bodyText: $body,
            attachments: $attachments,
        );
    }
}
