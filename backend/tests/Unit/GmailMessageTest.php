<?php

namespace Tests\Unit;

use App\Support\Gmail\GmailMessage;
use PHPUnit\Framework\TestCase;

class GmailMessageTest extends TestCase
{
    /** Gmail's "URL-safe" base64: - and _ instead of + and /, no padding. */
    private static function encode(string $text): string
    {
        return rtrim(strtr(base64_encode($text), '+/', '-_'), '=');
    }

    /** @return array<string, mixed> */
    private static function apiMessage(array $payload, array $extra = []): array
    {
        return [
            'id' => 'msg-1',
            'threadId' => 'thread-1',
            'internalDate' => '1793620800000', // 2026-11-02 12:00:00 UTC
            'snippet' => 'Don&#39;t forget the medication list',
            'payload' => $payload,
            ...$extra,
        ];
    }

    public function test_a_multipart_email_gives_its_text_body_and_attachment_names(): void
    {
        $message = GmailMessage::fromApi(self::apiMessage([
            'mimeType' => 'multipart/mixed',
            'headers' => [
                ['name' => 'From', 'value' => 'Maria Rivera <Maria.Rivera@Example.test>'],
                ['name' => 'To', 'value' => '"Burgess, Alison" <alison@gmail.test>, paralegal@firm.test'],
                ['name' => 'Cc', 'value' => 'daniel.rivera@example.test'],
                ['name' => 'Subject', 'value' => 'Mom’s appointment'],
            ],
            'parts' => [
                [
                    'mimeType' => 'multipart/alternative',
                    'parts' => [
                        ['mimeType' => 'text/plain', 'body' => ['data' => self::encode("Hi,\r\nPlease see attached.\r\nMaria")]],
                        ['mimeType' => 'text/html', 'body' => ['data' => self::encode('<p>Hi,</p><p>HTML version</p>')]],
                    ],
                ],
                ['mimeType' => 'application/pdf', 'filename' => 'medication-list.pdf', 'body' => ['attachmentId' => 'att-9', 'size' => 2048]],
            ],
        ]));

        $this->assertSame('thread-1', $message->threadId);
        $this->assertSame(['name' => 'Maria Rivera', 'email' => 'maria.rivera@example.test'], $message->from); // addresses lower-cased
        $this->assertSame([
            ['name' => 'Burgess, Alison', 'email' => 'alison@gmail.test'], // the comma inside quotes is part of the name
            ['name' => null, 'email' => 'paralegal@firm.test'],
        ], $message->to);
        $this->assertSame('Mom’s appointment', $message->subject);
        $this->assertSame("Hi,\nPlease see attached.\nMaria", $message->bodyText); // the plain part wins over HTML
        $this->assertSame("Don't forget the medication list", $message->snippet);
        $this->assertSame('2026-11-02T12:00:00+00:00', $message->sentAt->toIso8601String());
        $this->assertSame([['attachment_id' => 'att-9', 'filename' => 'medication-list.pdf', 'mime_type' => 'application/pdf', 'size' => 2048]], $message->attachments);
        $this->assertSame(['maria.rivera@example.test', 'alison@gmail.test', 'paralegal@firm.test', 'daniel.rivera@example.test'], $message->addresses());
    }

    public function test_an_html_only_email_is_kept_as_text_without_scripts_or_tags(): void
    {
        $message = GmailMessage::fromApi(self::apiMessage([
            'mimeType' => 'text/html',
            'headers' => [['name' => 'From', 'value' => 'court@example.test'], ['name' => 'Subject', 'value' => 'Hearing notice']],
            'body' => ['data' => self::encode('<html><head><style>p{color:red}</style></head><body><p>Hearing on <b>Nov&nbsp;20</b>.</p><script>steal()</script><p>Room 2</p></body></html>')],
        ]));

        $this->assertSame("Hearing on Nov\u{a0}20.\nRoom 2", $message->bodyText);
        $this->assertStringNotContainsString('steal', $message->bodyText);
        $this->assertStringNotContainsString('color', $message->bodyText);
    }

    public function test_other_character_sets_are_converted_to_utf8(): void
    {
        $message = GmailMessage::fromApi(self::apiMessage([
            'mimeType' => 'text/plain',
            'headers' => [
                ['name' => 'From', 'value' => 'jose@example.test'],
                ['name' => 'Content-Type', 'value' => 'text/plain; charset="ISO-8859-1"'],
            ],
            'body' => ['data' => self::encode(mb_convert_encoding('Señora Pérez', 'ISO-8859-1', 'UTF-8'))],
        ]));

        $this->assertSame('Señora Pérez', $message->bodyText);
    }

    public function test_a_missing_subject_and_body_still_make_a_valid_message(): void
    {
        $message = GmailMessage::fromApi(self::apiMessage(['mimeType' => 'text/plain', 'headers' => [['name' => 'From', 'value' => 'a@example.test']]]));

        $this->assertSame('(no subject)', $message->subject);
        $this->assertSame('', $message->bodyText);
        $this->assertSame([], $message->to);
    }

    public function test_garbage_in_an_address_header_is_skipped(): void
    {
        $this->assertSame(
            [['name' => null, 'email' => 'ok@example.test']],
            GmailMessage::parseAddresses('undisclosed-recipients:;, ok@example.test, "Just a name"'),
        );
    }
}
