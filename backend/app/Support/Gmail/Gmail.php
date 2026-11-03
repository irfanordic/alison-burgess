<?php

namespace App\Support\Gmail;

use App\Exceptions\GmailAccessRevoked;

/**
 * Everything the app asks Google: the OAuth "connect" handshake and reading mail.
 *
 * An interface, so the app can talk to the real Gmail (GoogleGmail) or to a
 * pretend mailbox for demos (FakeGmail) without knowing which one it has.
 * AppServiceProvider picks one from config('services.gmail.driver').
 */
interface Gmail
{
    /** The only permission we ask for: read mail. We never send, delete or label anything. */
    public const SCOPE = 'https://www.googleapis.com/auth/gmail.readonly';

    /** Google's consent page. `$state` comes back to us unchanged, so we can check the reply is ours. */
    public function authorizationUrl(string $state): string;

    /** Trades the one-time code Google sent back for tokens. */
    public function exchangeCode(string $code): GoogleTokens;

    /**
     * A fresh access token from the long-lived refresh token.
     *
     * @throws GmailAccessRevoked when the member removed our access in their Google account
     */
    public function refresh(string $refreshToken): GoogleTokens;

    /** Tells Google to cancel the token, so it stops working even if someone copied it. */
    public function revoke(string $token): void;

    /** The address of the connected mailbox, e.g. alison@gmail.com. */
    public function emailAddress(string $accessToken): string;

    /**
     * Ids of messages matching a Gmail search such as "after:1730000000 {from:a@x.com to:a@x.com}".
     *
     * @return list<string>
     */
    public function searchMessageIds(string $accessToken, string $query, int $limit): array;

    public function message(string $accessToken, string $messageId): GmailMessage;

    /**
     * Headers and preview only (no body), for showing search results. Asked for
     * all at once rather than one after another.
     *
     * @param  list<string>  $messageIds
     * @return list<GmailMessage> in the same order; bodyText and attachments are empty
     */
    public function messageSummaries(string $accessToken, array $messageIds): array;

    /**
     * Ids of every message in a conversation, oldest first.
     *
     * @return list<string>
     */
    public function threadMessageIds(string $accessToken, string $threadId): array;

    /** The bytes of one attachment. */
    public function attachment(string $accessToken, string $messageId, string $attachmentId): string;
}
