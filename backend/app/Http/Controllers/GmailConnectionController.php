<?php

namespace App\Http\Controllers;

use App\Actions\DisconnectGmailAccount;
use App\Jobs\SyncGmailMailbox;
use App\Models\GmailAccount;
use App\Support\Gmail\Gmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The current member's own Gmail connection (Settings → Email). Every member
 * may connect their own mailbox; nobody can see or change anyone else's.
 */
class GmailConnectionController extends Controller
{
    /** How long the member has to finish Google's consent screen. */
    public const STATE_MINUTES = 10;

    public const STATE_SESSION_KEY = 'gmail_oauth';

    /** GET /api/gmail — is Gmail available on this server, and is my mailbox connected? */
    public function show(Request $request): JsonResponse
    {
        $account = $this->account($request);

        return response()->json([
            'available' => self::available(),
            'driver' => config('services.gmail.driver'),
            'account' => $account ? [
                'email' => $account->email,
                'connected_at' => $account->created_at->toIso8601String(),
                'last_synced_at' => $account->last_synced_at?->toIso8601String(),
                'needs_reconnect' => $account->needsReconnect(),
            ] : null,
        ]);
    }

    /**
     * POST /api/gmail/connect — the Google consent page to send the browser to.
     *
     * The random `state` is remembered in the member's session. Google hands it
     * back on the callback, and we only accept a callback whose state matches.
     * Without that check, an attacker could send you a link that finishes *their*
     * Google login in *your* session, quietly connecting their mailbox to your
     * account (a "login CSRF").
     */
    public function connect(Request $request, Gmail $gmail): JsonResponse
    {
        if (! self::available()) {
            return response()->json(['message' => 'Gmail isn’t set up on this server yet.'], 503);
        }

        // The state lives in the login session, which only our own frontend has.
        if (! $request->hasSession()) {
            return response()->json(['message' => 'Connect Gmail from the app’s settings page.'], 400);
        }

        $state = Str::random(40);
        $request->session()->put(self::STATE_SESSION_KEY, [
            'state' => $state,
            'firm_id' => $request->user()->current_firm_id,
            'expires_at' => now()->addMinutes(self::STATE_MINUTES)->getTimestamp(),
        ]);

        return response()->json(['url' => $gmail->authorizationUrl($state)]);
    }

    /** POST /api/gmail/sync — check for new emails now instead of waiting for the next run. */
    public function sync(Request $request): JsonResponse
    {
        $account = $this->account($request);

        if ($account === null) {
            return response()->json(['message' => 'Connect your Gmail first.'], 404);
        }
        if ($account->needsReconnect()) {
            return response()->json(['message' => 'Google stopped accepting our access. Please reconnect your Gmail.'], 409);
        }

        SyncGmailMailbox::dispatch($account->id);

        return response()->json(['message' => 'Checking for new emails…'], 202);
    }

    /** DELETE /api/gmail — disconnect: tokens deleted (and cancelled at Google), filed emails kept. */
    public function destroy(Request $request, DisconnectGmailAccount $disconnect): JsonResponse
    {
        $account = $this->account($request);

        if ($account !== null) {
            $disconnect->handle($account);
        }

        return response()->json(null, 204);
    }

    /** The real Gmail needs our Google OAuth client; the pretend one doesn't. */
    public static function available(): bool
    {
        return config('services.gmail.driver') === 'fake' || filled(config('services.google.client_id'));
    }

    private function account(Request $request): ?GmailAccount
    {
        return GmailAccount::where('user_id', $request->user()->id)->first();
    }
}
