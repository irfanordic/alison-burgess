<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Gmail (F8). Create the OAuth client in Google Cloud Console (see docs/learning/18-gmail-connect.md).
    // The redirect goes through the frontend's /backend proxy so the login session cookie comes along.
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', rtrim((string) env('FRONTEND_URL', 'http://localhost:3000'), '/').'/backend/gmail/callback'),
        // "Sign in with Google" uses the same OAuth client with its own return address
        // (add both addresses to the client's "Authorized redirect URIs").
        'login_redirect' => env('GOOGLE_LOGIN_REDIRECT_URI', rtrim((string) env('FRONTEND_URL', 'http://localhost:3000'), '/').'/backend/auth/google/callback'),
    ],

    'gmail' => [
        // "google" talks to the real Gmail API. "fake" is a pretend mailbox with a few
        // fictional emails, for demos and local work without a Google Cloud project.
        'driver' => env('GMAIL_DRIVER', 'google'),
        'sync_minutes' => 15,
        'first_sync_days' => 30, // how far back the first sync looks
    ],

    // Staging only: the secret a timer sends to POST /api/cron/run (see CronController).
    'cron' => [
        'secret' => env('CRON_SECRET', ''),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
