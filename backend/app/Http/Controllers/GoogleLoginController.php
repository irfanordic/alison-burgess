<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use App\Support\Google\GoogleIdentity;
use App\Support\Google\GoogleSignIn;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;

/**
 * "Sign in with Google" for people who already have an account here.
 *
 * It never creates accounts: a new firm signs up with the form (it needs a firm
 * name), and staff join through an invitation. Google only proves "this person
 * controls alison@gmail.com"; we then look for the member with that address.
 * Two-factor still applies: Google replaces the password, not the code.
 */
class GoogleLoginController extends Controller
{
    public const STATE_SESSION_KEY = 'google_login';

    /** How long the visitor has to finish Google's account picker. */
    public const STATE_MINUTES = 10;

    /** GET /api/auth/options — public: which ways to log in this server offers. */
    public function options(): JsonResponse
    {
        return response()->json(['google' => GoogleSignIn::available()]);
    }

    /**
     * GET /auth/google/redirect — the "Sign in with Google" button is a plain link here.
     *
     * Like Gmail connect, a random `state` goes into the session and must come back
     * unchanged; otherwise someone could finish a Google sign-in in *your* browser
     * and log you into *their* account (login CSRF).
     */
    public function redirect(Request $request, GoogleSignIn $google): RedirectResponse
    {
        if ($request->user() !== null) {
            return redirect()->away($this->frontend(self::safeNext($request->query('next')))); // already logged in
        }
        if (! GoogleSignIn::available()) {
            return $this->toLogin('unavailable');
        }

        $state = Str::random(40);
        $request->session()->put(self::STATE_SESSION_KEY, [
            'state' => $state,
            'next' => self::safeNext($request->query('next')),
            'expires_at' => now()->addMinutes(self::STATE_MINUTES)->getTimestamp(),
        ]);

        return redirect()->away($google->authorizationUrl($state));
    }

    /** GET /auth/google/callback — Google sends the browser back here. */
    public function callback(Request $request, GoogleSignIn $google): RedirectResponse
    {
        // pull() = read and forget, so each state works only once.
        $expected = $request->session()->pull(self::STATE_SESSION_KEY);
        $stateIsValid = is_array($expected)
            && is_string($request->query('state'))
            && hash_equals($expected['state'], $request->query('state'))
            && $expected['expires_at'] >= now()->getTimestamp();

        if (! $stateIsValid) {
            return $this->toLogin('expired');
        }
        if ($request->query('error') !== null) {
            return $this->toLogin('denied'); // they closed Google's account picker
        }
        if (! is_string($request->query('code'))) {
            return $this->toLogin('error');
        }

        try {
            $identity = $google->identity($request->query('code'));
        } catch (RequestException|ConnectionException) {
            return $this->toLogin('error');
        }

        if ($identity->id === '' || ! $identity->emailVerified) {
            return $this->toLogin('unverified');
        }

        $user = $this->findMember($identity);
        if ($user === null) {
            Audit::record('auth.login_failed', null, metadata: ['email' => $identity->email, 'via' => 'google'], actor: null);

            return $this->toLogin('no-account');
        }

        if ($user->google_id === null) {
            $user->forceFill(['google_id' => $identity->id])->save();
            Audit::record('auth.google_linked', $user, after: ['email' => $identity->email], actor: $user);
        }

        // Same hand-off Fortify uses after a correct password: remember who is
        // half-way through logging in; the frontend then asks for the 6-digit code.
        if ($user->hasTwoFactorEnabled()) {
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => false]);
            TwoFactorAuthenticationChallenged::dispatch($user);

            return $this->toLogin('two-factor', $expected['next']);
        }

        Auth::guard('web')->login($user);
        // A new session id after logging in, so an id an attacker planted beforehand is useless ("session fixation").
        $request->session()->regenerate();

        return redirect()->away($this->frontend($expected['next']));
    }

    /**
     * Match on Google's permanent id first. Otherwise on the verified address, but
     * only for a member not yet linked to a *different* Google account.
     */
    private function findMember(GoogleIdentity $identity): ?User
    {
        $linked = User::where('google_id', $identity->id)->first();
        if ($linked !== null) {
            return $linked;
        }

        $byEmail = User::whereRaw('lower(email) = ?', [$identity->email])->first();

        return $byEmail !== null && $byEmail->google_id === null ? $byEmail : null;
    }

    /** Only paths inside our app (see frontend/src/lib/safe-redirect.ts for why). */
    public static function safeNext(mixed $next): string
    {
        if (! is_string($next) || ! str_starts_with($next, '/') || str_starts_with($next, '//') || str_starts_with($next, '/\\')) {
            return '/dashboard';
        }

        return $next;
    }

    private function toLogin(string $outcome, ?string $next = null): RedirectResponse
    {
        $query = http_build_query(array_filter(['google' => $outcome, 'next' => $next]));

        return redirect()->away($this->frontend('/login?'.$query));
    }

    private function frontend(string $path): string
    {
        return rtrim(config('app.frontend_url'), '/').$path;
    }
}
