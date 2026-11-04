<?php

namespace App\Support\Google;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * "Sign in with Google": who is this person, according to Google?
 *
 * The same OAuth dance as Gmail (lesson 18), but we only ask for `openid email`:
 * Google's id for the account and its address. No mailbox access, no refresh token.
 * We trade the one-time code for an access token ourselves (server to Google, with
 * our client secret), then ask Google's "userinfo" endpoint whose account it is.
 */
class GoogleSignIn
{
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const USERINFO_URL = 'https://openidconnect.googleapis.com/v1/userinfo';

    public const SCOPE = 'openid email';

    /** Sign-in needs our Google OAuth client (the same one Gmail uses). */
    public static function available(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function authorizationUrl(string $state): string
    {
        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => config('services.google.login_redirect'),
            'response_type' => 'code',
            'scope' => self::SCOPE,
            'prompt' => 'select_account', // let people with several Google accounts pick one
            'state' => $state,
        ]);
    }

    /**
     * @throws RequestException|ConnectionException when Google refuses the code or can't be reached
     */
    public function identity(string $code): GoogleIdentity
    {
        $accessToken = (string) Http::asForm()->timeout(15)->post(self::TOKEN_URL, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'redirect_uri' => config('services.google.login_redirect'),
        ])->throw()->json('access_token');

        $info = Http::withToken($accessToken)->acceptJson()->timeout(15)
            ->get(self::USERINFO_URL)->throw()->json();

        return new GoogleIdentity(
            id: (string) ($info['sub'] ?? ''),
            email: mb_strtolower((string) ($info['email'] ?? '')),
            emailVerified: ($info['email_verified'] ?? false) === true,
        );
    }
}
