# Lesson 21 — Sign in with Google (M7, part 2)

## Why a law firm app wants this

*(Simplified for understanding. It's not legal advice.)*

Lawyers already protect their Google account carefully. It holds their client email, and it often has Google's own 2-step verification. "Continue with Google" lets them use that account here instead of remembering one more password. It also means one less password for an attacker to guess or phish.

Two promises stay in place:
- **Nobody gets in just by having a Google account.** Google only proves "this person controls `alison@gmail.com`". We then look for a **member** with that address. A stranger gets "no account here", and the attempt goes into the audit log. New firms still sign up with the form (it needs a firm name). Staff still join through an **invitation**.
- **Two-factor still applies.** If a member turned on the 6-digit code (lesson 03), Google replaces the *password* step, not the code.

---

## What we built
- A **Continue with Google** button on the login page, under the usual form. It only appears when the server has a Google OAuth client set up (`GET /api/auth/options` tells the page).
- `GET /auth/google/redirect` sends the browser to Google, asking only for `openid email`: who you are, nothing else. There's no mailbox access; that's still the separate **Connect Gmail** in Settings.
- `GET /auth/google/callback` is where Google sends the browser back. It checks the `state`, swaps the one-time code for Google's answer, finds the member and logs them in. With two-factor on, it hands over to the code step instead.
- **Linking**: the first Google sign-in saves Google's permanent account id (`users.google_id`). Later sign-ins match on that id, so they keep working even if the address on the Google account changes.
- Clear messages on the login page when it doesn't work (`?google=no-account`, `denied`, `expired`, …).
- Audit log: `auth.google_linked` (first time), the usual `auth.login`, and `auth.login_failed` for strangers.

## Set it up

### Locally
In Google Cloud Console, open the OAuth client you made in lesson 18 → **Authorized redirect URIs → Add URI**:
```
http://localhost:3000/backend/auth/google/callback
```
`GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` are already in your `backend/.env` from lesson 18, so there's nothing else to do. Run `php artisan migrate` (it adds `google_id`), then reload `/login`.

### On staging
1. Google Cloud Console → same client → add `📝 Site URL/backend/auth/google/callback` (for example `https://alison-burgess.vercel.app/backend/auth/google/callback`).
2. On Render, set `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` if lesson 20 step 8 hasn't already. The return address works itself out from `FRONTEND_URL`. Set `GOOGLE_LOGIN_REDIRECT_URI` only if you need a different one.
3. Is your OAuth consent screen still in **Testing** mode? Then only the Google accounts listed under **Test users** can sign in. That's fine for staging.

### Try it
Your Google address has to belong to a member. Either invite it from Settings → Members, or register a firm with it. Log out, click **Continue with Google**, and pick that account. Then try a Google account that isn't a member: you'll see the "no account here" message.

## Concepts

### OAuth vs. "sign in with": the same dance, a different question
Lesson 18 used OAuth to ask *"may we read your mail?"* (a permission). Sign-in asks *"who are you?"* (an identity). That second use is called **OpenID Connect**: OAuth plus the `openid` scope and a standard "userinfo" answer with these fields:
- `sub`: Google's permanent id for the account
- `email`
- `email_verified`

The steps are the same as lesson 18: redirect to Google, get a one-time code back, swap it server-to-server using our client secret.

### Why match on `sub` and not just the email?
An address can change hands. Someone renames their Google account, or a company re-uses `paralegal@firm.com` for a new hire. `sub` never changes for an account. So:
1. Look for a member with this `sub`.
2. Otherwise, look for a member with this **verified** email who isn't linked to a *different* Google account yet. Then link them.

We also refuse unverified addresses. Otherwise someone could create a Google account claiming your address and walk in.

### `state`, again: stopping login CSRF
Without the random `state` saved in the session, an attacker could start a Google sign-in with *their* account and trick your browser into finishing it. You'd be logged into *their* account without noticing, and anything you typed in (client notes!) would land in their hands. We remember `state` in the session, pull it out exactly once, and compare it with `hash_equals`.

### Session fixation
After logging someone in we call `$request->session()->regenerate()`, which gives them a **new session id**. If an attacker had somehow planted a session id in your browser before you logged in, that old id is now worthless. Fortify does the same after a password login.

### Handing over to two-factor
Fortify's password login doesn't log a 2FA user in straight away. It saves `login.id` in the session and asks for the code. The `/auth/two-factor-challenge` endpoint then reads `login.id`. Our Google callback does exactly the same hand-off, then redirects to `/login?google=two-factor`, which opens the form at the code step.

## 🔦 Syntax spotlight: `redirect()->away()`
**What it is:** a redirect to an exact URL, without Laravel trying to make it "belong" to this app.

```php
return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?...');
return redirect()->away(rtrim(config('app.frontend_url'), '/').'/login?google=denied');
```

**Why not `redirect('/login')`?** That builds an address on the **backend's** host (Render). Our pages live on the **frontend's** host (Vercel), so we always build the full frontend URL ourselves.

**Never with user input as-is.** The `?next=` value is checked first (`GoogleLoginController::safeNext`, the same rule as `frontend/src/lib/safe-redirect.ts`). Otherwise `?next=//evil.example` would turn our login into an "open redirect" for phishing links.

## Your turn
Still waiting from earlier milestones: **"Unfile"** (lesson 18/19). M7's own slice comes later (the onboarding checklist).

## Interview questions
- *What's the difference between OAuth and OpenID Connect?* OAuth grants an app permission to act on your data (authorisation). OpenID Connect adds a standard way to learn who the user is (authentication) on top of OAuth.
- *Why shouldn't social login auto-create accounts in a multi-tenant app?* Signing up needs information and consent (firm name, invitations, roles). Anyone with a Google account could otherwise create accounts or slip into a firm.
- *Why store the provider's user id instead of matching on email every time?* Emails change and get re-used. The provider's subject id is stable for the account.
- *What's session fixation and how do you prevent it?* An attacker gets you to use a session id they know, then rides your login. Prevent it by issuing a new session id at login.
- *Does social login remove the need for 2FA?* No. Keep your own second factor if users enabled it: the identity provider's security is outside your control.
