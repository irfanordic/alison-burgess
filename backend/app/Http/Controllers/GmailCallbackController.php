<?php

namespace App\Http\Controllers;

use App\Actions\DisconnectGmailAccount;
use App\Jobs\SyncGmailMailbox;
use App\Models\GmailAccount;
use App\Support\Audit;
use App\Support\Gmail\Gmail;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * GET /gmail/callback — where Google sends the browser back after the consent screen.
 *
 * It's a normal page visit (not a call from our frontend's JavaScript), so it
 * lives in routes/web.php with the session, and always answers with a redirect
 * back to Settings → Email, carrying a short outcome code (?gmail=connected).
 */
class GmailCallbackController extends Controller
{
    public function __invoke(Request $request, Gmail $gmail, DisconnectGmailAccount $disconnect): RedirectResponse
    {
        $user = $request->user();
        if ($user === null) {
            return $this->back('/login', null);
        }

        // pull() = read and forget: each state works once.
        $expected = $request->session()->pull(GmailConnectionController::STATE_SESSION_KEY);
        $stateIsValid = is_array($expected)
            && is_string($request->query('state'))
            && hash_equals($expected['state'], $request->query('state'))
            && $expected['expires_at'] >= now()->getTimestamp()
            && (int) $expected['firm_id'] === (int) $user->current_firm_id;

        if (! $stateIsValid) {
            return $this->back('/settings/email', 'expired');
        }
        if ($request->query('error') !== null) {
            return $this->back('/settings/email', 'denied'); // they clicked "Cancel" on Google's page
        }
        if (! is_string($request->query('code'))) {
            return $this->back('/settings/email', 'error');
        }

        try {
            $tokens = $gmail->exchangeCode($request->query('code'));

            if (! $tokens->allowsReadingMail() || $tokens->refreshToken === null) {
                $gmail->revoke($tokens->accessToken);

                return $this->back('/settings/email', 'permission');
            }

            $email = $gmail->emailAddress($tokens->accessToken);
        } catch (RequestException|ConnectionException) {
            return $this->back('/settings/email', 'error');
        }

        // Connecting a different Google account replaces the old one, with the same clean-up as disconnecting.
        $previous = GmailAccount::where('user_id', $user->id)->first();
        if ($previous !== null && $previous->email !== $email) {
            $disconnect->handle($previous);
            $previous = null;
        }

        $account = DB::transaction(function () use ($previous, $user, $tokens, $email) {
            $account = $previous ?? new GmailAccount;
            $account->forceFill([
                'firm_id' => $user->current_firm_id,
                'user_id' => $user->id,
                'email' => $email,
                'access_token' => $tokens->accessToken,
                'refresh_token' => $tokens->refreshToken,
                'token_expires_at' => $tokens->expiresAt,
                'needs_reconnect_at' => null,
            ])->save();

            Audit::record($previous ? 'gmail.reconnected' : 'gmail.connected', $account, after: ['email' => $email]);

            return $account;
        });

        SyncGmailMailbox::dispatch($account->id);

        return $this->back('/settings/email', 'connected');
    }

    private function back(string $path, ?string $outcome): RedirectResponse
    {
        $url = rtrim(config('app.frontend_url'), '/').$path.($outcome ? "?gmail={$outcome}" : '');

        return redirect()->away($url);
    }
}
