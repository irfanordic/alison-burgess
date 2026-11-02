<?php

namespace App\Support\Gmail;

use App\Exceptions\GmailAccessRevoked;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The real Gmail, over HTTPS, with Laravel's HTTP client.
 *
 * OAuth in one paragraph: we send the member to Google's consent page. If they
 * agree, Google sends them back to us with a one-time `code`. We trade the code
 * (plus our client secret, which only the server knows) for two tokens: an
 * access token that opens the mailbox for about an hour, and a refresh token
 * that gets new access tokens. We never see the member's Google password.
 */
class GoogleGmail implements Gmail
{
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    private const API_URL = 'https://gmail.googleapis.com/gmail/v1/users/me';

    public function __construct(
        private string $clientId,
        private string $clientSecret,
        private string $redirectUri,
    ) {}

    public function authorizationUrl(string $state): string
    {
        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'response_type' => 'code',
            'scope' => self::SCOPE,
            'access_type' => 'offline', // also give us a refresh token, so syncing works while they're away
            'prompt' => 'consent', // always ask, so Google always sends a refresh token
            'state' => $state,
        ]);
    }

    public function exchangeCode(string $code): GoogleTokens
    {
        $response = Http::asForm()->timeout(15)->post(self::TOKEN_URL, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'redirect_uri' => $this->redirectUri,
        ])->throw();

        return GoogleTokens::fromResponse($response->json());
    }

    public function refresh(string $refreshToken): GoogleTokens
    {
        $response = Http::asForm()->timeout(15)->post(self::TOKEN_URL, [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
        ]);

        // "invalid_grant" = this refresh token is dead. Retrying won't help.
        if ($response->status() === 400 && $response->json('error') === 'invalid_grant') {
            throw new GmailAccessRevoked('Google rejected the refresh token.');
        }

        return GoogleTokens::fromResponse($response->throw()->json());
    }

    public function revoke(string $token): void
    {
        try {
            Http::asForm()->timeout(10)->post(self::REVOKE_URL, ['token' => $token])->throw();
        } catch (RequestException) {
            // Already revoked or expired: either way it no longer works, which is what we wanted.
        }
    }

    public function emailAddress(string $accessToken): string
    {
        return mb_strtolower((string) $this->api($accessToken)->get(self::API_URL.'/profile')->throw()->json('emailAddress'));
    }

    public function searchMessageIds(string $accessToken, string $query, int $limit): array
    {
        $ids = [];
        $pageToken = null;

        // Google answers in pages of up to 500 ids; keep asking until we have enough.
        do {
            $page = $this->api($accessToken)->get(self::API_URL.'/messages', array_filter([
                'q' => $query,
                'maxResults' => min(500, $limit - count($ids)),
                'pageToken' => $pageToken,
            ]))->throw()->json();

            foreach ($page['messages'] ?? [] as $message) {
                $ids[] = (string) $message['id'];
            }
            $pageToken = $page['nextPageToken'] ?? null;
        } while ($pageToken !== null && count($ids) < $limit);

        return $ids;
    }

    public function message(string $accessToken, string $messageId): GmailMessage
    {
        $json = $this->api($accessToken)
            ->get(self::API_URL.'/messages/'.rawurlencode($messageId), ['format' => 'full'])
            ->throw()
            ->json();

        return GmailMessage::fromApi($json);
    }

    public function messageSummaries(string $accessToken, array $messageIds): array
    {
        // A pool sends the requests side by side: 20 search results arrive in
        // about the time of one, instead of one after another.
        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn (string $id) => $pool->withToken($accessToken)->acceptJson()->timeout(20)
                ->get(self::API_URL.'/messages/'.rawurlencode($id), ['format' => 'metadata']),
            $messageIds,
        ));

        return array_map(function ($response) {
            if ($response instanceof Throwable) {
                throw $response;
            }

            return GmailMessage::fromApi($response->throw()->json());
        }, $responses);
    }

    public function threadMessageIds(string $accessToken, string $threadId): array
    {
        $thread = $this->api($accessToken)
            ->get(self::API_URL.'/threads/'.rawurlencode($threadId), ['format' => 'minimal'])
            ->throw()
            ->json();

        return array_map(fn (array $message) => (string) $message['id'], $thread['messages'] ?? []);
    }

    public function attachment(string $accessToken, string $messageId, string $attachmentId): string
    {
        $data = (string) $this->api($accessToken)
            ->timeout(60) // up to 50 MB
            ->get(self::API_URL.'/messages/'.rawurlencode($messageId).'/attachments/'.rawurlencode($attachmentId))
            ->throw()
            ->json('data');

        return (string) base64_decode(strtr($data, '-_', '+/'), true);
    }

    /** Signed in as the member, with a time limit and a retry for Google's occasional hiccups. */
    private function api(string $accessToken): PendingRequest
    {
        return Http::withToken($accessToken)
            ->acceptJson()
            ->timeout(20)
            ->retry([200, 1000], when: fn ($exception) => $exception instanceof RequestException && $exception->response->serverError());
    }
}
