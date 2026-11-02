<?php

namespace App\Support\Gmail;

use Carbon\CarbonImmutable;

/**
 * One email, as we keep it: who, when, subject, the plain text, and the names
 * of any attachments. Built from Gmail's API format by fromApi().
 */
final readonly class GmailMessage
{
    /** Longer bodies are cut: enough to read, without storing a 5 MB newsletter. */
    public const MAX_BODY_CHARACTERS = 100_000;

    /**
     * @param  array{name: ?string, email: string}  $from
     * @param  list<array{name: ?string, email: string}>  $to
     * @param  list<array{name: ?string, email: string}>  $cc
     * @param  list<array{attachment_id: string, filename: string, mime_type: string, size: int}>  $attachments
     */
    public function __construct(
        public string $id,
        public string $threadId,
        public array $from,
        public array $to,
        public array $cc,
        public string $subject,
        public CarbonImmutable $sentAt,
        public string $snippet,
        public string $bodyText,
        public array $attachments,
    ) {}

    /** Every address on the message, lower-case. @return list<string> */
    public function addresses(): array
    {
        return array_values(array_unique(array_map(
            fn (array $address) => $address['email'],
            [$this->from, ...$this->to, ...$this->cc],
        )));
    }

    /**
     * From a users.messages.get response (format=full).
     *
     * @param  array<string, mixed>  $json
     */
    public static function fromApi(array $json): self
    {
        $payload = $json['payload'] ?? [];
        $headers = self::headers($payload['headers'] ?? []);

        $plain = null;
        $html = null;
        $attachments = [];
        self::walk($payload, $plain, $html, $attachments);

        $body = $plain ?? ($html !== null ? self::htmlToText($html) : '');

        return new self(
            id: (string) $json['id'],
            threadId: (string) $json['threadId'],
            from: self::parseAddresses($headers['from'] ?? '')[0] ?? ['name' => null, 'email' => 'unknown'],
            to: self::parseAddresses($headers['to'] ?? ''),
            cc: self::parseAddresses($headers['cc'] ?? ''),
            subject: self::clean($headers['subject'] ?? '', 500) ?: '(no subject)',
            // internalDate is when Gmail received it, in milliseconds. More trustworthy
            // than the Date header, which the sender's computer writes.
            sentAt: CarbonImmutable::createFromTimestampMs((int) ($json['internalDate'] ?? 0)),
            // Gmail's preview line arrives HTML-escaped ("Don&#39;t").
            snippet: self::clean(html_entity_decode((string) ($json['snippet'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 500),
            bodyText: self::clean($body, self::MAX_BODY_CHARACTERS),
            attachments: $attachments,
        );
    }

    /**
     * Splits a header like `"Rivera, Maria" <maria@x.test>, bob@y.test` into addresses.
     * Commas inside quotes or <…> don't separate addresses.
     *
     * @return list<array{name: ?string, email: string}>
     */
    public static function parseAddresses(string $header): array
    {
        $parts = [];
        $current = '';
        $inQuotes = false;
        $inAngle = false;

        foreach (mb_str_split($header) as $char) {
            if ($char === '"') {
                $inQuotes = ! $inQuotes;
            } elseif ($char === '<' && ! $inQuotes) {
                $inAngle = true;
            } elseif ($char === '>' && ! $inQuotes) {
                $inAngle = false;
            } elseif ($char === ',' && ! $inQuotes && ! $inAngle) {
                $parts[] = $current;
                $current = '';

                continue;
            }
            $current .= $char;
        }
        $parts[] = $current;

        $addresses = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if (preg_match('/^(.*)<([^<>\s]+@[^<>\s]+)>$/u', $part, $match)) {
                $name = trim($match[1], " \t\"'");
                $addresses[] = ['name' => $name === '' ? null : self::clean($name, 255), 'email' => mb_strtolower($match[2])];
            } elseif (preg_match('/^[^<>\s"]+@[^<>\s"]+$/u', $part)) {
                $addresses[] = ['name' => null, 'email' => mb_strtolower($part)];
            }
        }

        return $addresses;
    }

    /**
     * @param  list<array{name: string, value: string}>  $headers
     * @return array<string, string> lower-case header name => value
     */
    private static function headers(array $headers): array
    {
        $byName = [];
        foreach ($headers as $header) {
            $byName[mb_strtolower($header['name'])] ??= (string) $header['value'];
        }

        return $byName;
    }

    /**
     * An email is a tree of parts (text, HTML, attachments, parts inside parts).
     * Walks it and picks out the first plain-text body, the first HTML body,
     * and every attachment.
     *
     * @param  array<string, mixed>  $part
     * @param  list<array{attachment_id: string, filename: string, mime_type: string, size: int}>  $attachments
     */
    private static function walk(array $part, ?string &$plain, ?string &$html, array &$attachments): void
    {
        $mimeType = mb_strtolower((string) ($part['mimeType'] ?? ''));
        $filename = (string) ($part['filename'] ?? '');
        $body = $part['body'] ?? [];

        if ($filename !== '' && isset($body['attachmentId'])) {
            $attachments[] = [
                'attachment_id' => (string) $body['attachmentId'],
                'filename' => self::clean($filename, 255),
                'mime_type' => $mimeType ?: 'application/octet-stream',
                'size' => (int) ($body['size'] ?? 0),
            ];
        } elseif (isset($body['data']) && in_array($mimeType, ['text/plain', 'text/html'], true)) {
            $text = self::toUtf8(self::base64UrlDecode((string) $body['data']), self::charset($part['headers'] ?? []));
            if ($mimeType === 'text/plain') {
                $plain ??= $text;
            } else {
                $html ??= $text;
            }
        }

        foreach ($part['parts'] ?? [] as $child) {
            self::walk($child, $plain, $html, $attachments);
        }
    }

    /** Gmail uses base64 "URL-safe" encoding: - and _ instead of + and /. */
    private static function base64UrlDecode(string $data): string
    {
        return (string) base64_decode(strtr($data, '-_', '+/'), false);
    }

    /** @param  list<array{name: string, value: string}>  $headers */
    private static function charset(array $headers): ?string
    {
        $contentType = self::headers($headers)['content-type'] ?? '';

        return preg_match('/charset="?([\w.:-]+)"?/i', $contentType, $match) ? $match[1] : null;
    }

    private static function toUtf8(string $text, ?string $charset): string
    {
        if ($charset !== null && strcasecmp($charset, 'utf-8') !== 0 && in_array(mb_strtolower($charset), array_map('mb_strtolower', mb_list_encodings()), true)) {
            return mb_convert_encoding($text, 'UTF-8', $charset);
        }

        return $text;
    }

    /**
     * Keeps the words of an HTML email and throws away everything else. We never
     * show a sender's HTML: it could contain scripts or tracking images.
     */
    private static function htmlToText(string $html): string
    {
        $html = preg_replace('#<(script|style|head)\b[^>]*>.*?</\1>#is', '', $html) ?? '';
        $html = preg_replace('#<br\s*/?>|</(p|div|li|tr|h[1-6])>#i', "\n", $html) ?? '';
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $text) ?? '') ?? '';
    }

    /**
     * Valid UTF-8 without null bytes (Postgres refuses both), trimmed, at most $max characters.
     */
    private static function clean(string $text, int $max): string
    {
        return mb_substr(trim(mb_scrub(str_replace(["\r\n", "\0"], ["\n", ''], $text), 'UTF-8')), 0, $max);
    }
}
