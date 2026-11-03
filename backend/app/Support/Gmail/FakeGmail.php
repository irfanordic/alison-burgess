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

    /**
     * Understands just enough of Gmail's search language: "after:<seconds>", the
     * addresses in from:/to:/cc: terms, and plain words (matched anywhere).
     */
    public function searchMessageIds(string $accessToken, string $query, int $limit): array
    {
        $after = preg_match('/after:(\d+)/', $query, $match) ? (int) $match[1] : 0;
        // Like Gmail, "from:maria" matches part of an address or name, not only a whole address.
        preg_match_all('/(from|to|cc):([^\s{}]+)/', $query, $matches, PREG_SET_ORDER);
        $people = array_map(fn (array $match) => [$match[1], mb_strtolower($match[2])], $matches);
        $words = array_filter(preg_split('/\s+/', mb_strtolower(trim((string) preg_replace('/after:\d+|(?:from|to|cc):[^\s{}]+|[{}]/', ' ', $query)))) ?: []);

        $ids = [];
        foreach (array_reverse($this->mailbox()) as $message) { // newest first, like Gmail
            $text = mb_strtolower(implode(' ', [$message->subject, $message->bodyText, $message->from['name'] ?? '', ...$message->addresses()]));
            $isMatch = $message->sentAt->getTimestamp() > $after
                && ($people === [] || array_filter($people, fn (array $person) => str_contains($this->peopleText($message, $person[0]), $person[1])) !== [])
                && array_filter($words, fn (string $word) => ! str_contains($text, $word)) === [];
            if ($isMatch) {
                $ids[] = $message->id;
            }
        }

        return array_slice($ids, 0, $limit);
    }

    /** The names and addresses in one field ("from", "to" or "cc") of a message, lower-case. */
    private function peopleText(GmailMessage $message, string $field): string
    {
        $addresses = match ($field) {
            'from' => [$message->from],
            'to' => $message->to,
            default => $message->cc,
        };

        return mb_strtolower(implode(' ', array_map(fn (array $address) => "{$address['name']} {$address['email']}", $addresses)));
    }

    public function message(string $accessToken, string $messageId): GmailMessage
    {
        return $this->mailbox()[$messageId];
    }

    public function messageSummaries(string $accessToken, array $messageIds): array
    {
        return array_map(fn (string $id) => $this->mailbox()[$id], $messageIds);
    }

    public function threadMessageIds(string $accessToken, string $threadId): array
    {
        return array_keys(array_filter($this->mailbox(), fn (GmailMessage $message) => $message->threadId === $threadId));
    }

    /** Every pretend attachment is the same tiny (but real) PDF, so the file-type check passes. */
    public function attachment(string $accessToken, string $messageId, string $attachmentId): string
    {
        return "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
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
