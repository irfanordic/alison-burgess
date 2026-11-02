# Lesson 18 — Connecting Gmail (M6, part 1)

## The law behind it, in plain English

*(Simplified for understanding. It's not legal advice.)*

**Emails are part of the case file.** A lawyer's file for a matter isn't just the court papers. It includes the letters and emails exchanged along the way: Dr. Patel sending the signed medical certificate, Maria asking what to bring to her mother's appointment. In Massachusetts the rules say that when a client asks for their file, the lawyer has to hand over the correspondence too (Mass. Rule of Professional Conduct 1.16(e)). Today many lawyers "file" an email by forwarding it to themselves or printing it to PDF, which is slow and easy to forget. This feature puts the emails on the matter, next to the documents and deadlines.

**Confidentiality: only what belongs there.** Lawyers must make "reasonable efforts" to keep client information from people who shouldn't see it (Rule 1.6(c)). A lawyer's mailbox also holds things that aren't any client's business: their own doctor, their bank, a friend who happens to be a client. So the app:
- only looks for emails with **people on the firm's open matters**, and never downloads the rest of the mailbox;
- treats every match as a **suggestion** that only the mailbox owner sees. Only once they click **File** does the rest of the firm see it. Picture Grace Okafor, a client who is also the lawyer's neighbour. Her "barbecue on Saturday?" email matches her address, but it has nothing to do with her father's estate. The lawyer clicks **Not related**, and nobody else ever sees it;
- is **read-only**: it can't send, delete or change anything in Gmail.

**Why the Google permission matters.** "Read your email" is one of the most sensitive permissions Google has. Google calls it a *restricted scope*. An app that asks for it may have up to 100 test users. To go beyond that, it needs Google's verification and a paid, independent security assessment. That's fine for the pilot (one firm), and it's already in the PRD as a must-do before selling to other lawyers.

---

## What we built
- **Settings → Email**: connect your Gmail (Google's own consent page), see when it last checked, **Check now**, **Disconnect**.
- **A sync every 15 minutes** (a queued job per mailbox): it asks Gmail only for messages to, from or copied to the people on open matters, stores them as text, and **suggests** each conversation for the matters those people are on.
- **Emails card on the matter page**: your suggestions (File on this matter / Not related), the filed conversations, and each conversation opened as readable messages with attachment names.
- **Disconnect** deletes the tokens straight away and cancels them at Google. It also deletes the suggestions you never filed. Filed emails stay: they're part of the case file.
- If you remove the app in your Google account, the next sync notices. Your connection is marked **Reconnect**, and syncing pauses.
- **A pretend mailbox** (`GMAIL_DRIVER=fake`) so all of this works without a Google Cloud project.

## Try it (no Google needed)
1. Run the migration: `php artisan migrate` (in `backend/`).
2. Make sure `backend/.env` has `GMAIL_DRIVER=fake`.
3. Log in as `lawyer@demo.test` → **Settings → Email → Connect Gmail**. You land back on the page with "Gmail connected".
4. The sync is a queued job, so something has to run the queue: `php artisan queue:work` (leave it running, or add `--stop-when-empty` for one go).
5. Open **Guardianship defense — Elena Rivera**: Dr. Patel's medical certificate is suggested. File it. The Okafor estate has Grace's email.
6. Notice what's *missing*: Maria's emails (she's only on the **closed** estate plan) and the garden-shop newsletter (nobody on a matter). That's the privacy rule at work.

## Setting up real Gmail (when you're ready)
This is the "Google Cloud project" that PRD §14 lists as M6's dependency. It's free.
1. Go to **console.cloud.google.com** and create a project ("Alison Burgess dev").
2. **APIs & Services → Library**: enable the **Gmail API**.
3. **Google Auth Platform**: set up the consent screen. Audience **External**, publishing status **Testing**, and add your own Gmail address as a **test user**. Data access: add the scope `…/auth/gmail.readonly`.
4. **Clients → Create client → Web application**. Under *Authorized redirect URIs* add exactly `http://localhost:3000/backend/gmail/callback`.
5. Put the client ID and secret in `backend/.env` (never in git):
   ```
   GMAIL_DRIVER=google
   GOOGLE_CLIENT_ID=…apps.googleusercontent.com
   GOOGLE_CLIENT_SECRET=…
   ```
6. Restart the backend and connect. Google warns "Google hasn't verified this app". That's expected in testing mode.

> **Why this matters: secrets live in `.env`, per environment.** The client secret proves to Google that a request comes from *our* server. If it were committed to git, anyone with the repo could pretend to be us. So each place the app runs (your laptop, staging, production) gets its own `.env` with its own values. Production will get a different OAuth client with the real domain as its redirect URI.

## Concepts

### OAuth: borrowing a key without learning the password
We never see the lawyer's Google password. Instead (the **authorization code flow**):
1. Our page asks the API for Google's consent URL, and the browser goes there.
2. The lawyer approves on **Google's** page.
3. Google sends the browser back to `/gmail/callback?code=…&state=…`.
4. Our **server** trades the one-time `code`, plus the **client secret** that only the server knows, for two tokens:
   - an **access token**, which opens the mailbox for about an hour;
   - a **refresh token**, which gets new access tokens, so syncing works while the lawyer is asleep.

Even if someone intercepts the `code` in step 3, it's useless to them without our secret, and it only works once.

### The `state` check (login CSRF)
Before sending you to Google, we put a random `state` in **your session**, and the callback only accepts a reply carrying that exact value (once, within 10 minutes). Without it, an attacker could finish *their own* Google login, then trick you into opening the callback link. Their mailbox would then be connected to *your* account, and they'd read whatever you file. `GmailConnectionTest::test_a_callback_without_our_state_is_refused` proves the check.

### Tokens encrypted at rest
`GmailAccount` casts both tokens as `'encrypted'`. Laravel encrypts on save and decrypts on read, using `APP_KEY`. A database backup that leaks shows gibberish (the test reads the raw row to prove it). One consequence: **lose or change `APP_KEY` and every token becomes unreadable**, so everyone would have to reconnect. The tokens are also `#[Hidden]`, so they can't slip into a JSON response.

### Data minimisation: ask for less
The sync never lists the mailbox. It sends Gmail a search built from the matter participants' addresses:
```
after:1793000000 {from:dr.patel@example.test to:dr.patel@example.test cc:dr.patel@example.test …}
```
(`{…}` means "any of these" in Gmail's search language.) Other emails never leave Google, not even their subject lines. Data you never collect can't leak. Addresses with spaces, braces or quotes are skipped, so a strange contact email can't change the meaning of the search (the same idea as SQL injection, in Gmail's language).

### An interface with two drivers
`App\Support\Gmail\Gmail` is an **interface**: a list of methods without code. `GoogleGmail` implements it over HTTPS. `FakeGmail` implements it with five made-up emails. `AppServiceProvider` decides which one the app gets, from config. The rest of the app (callback, sync) only knows "a Gmail", so demos work offline and production can't accidentally use the fake (the provider refuses it in production).

### One sync at a time per mailbox
`SyncGmailMailbox implements ShouldBeUnique`. Clicking **Check now** five times while a sync is waiting adds no extra jobs. Two syncs never race each other to store the same email twice. Each mailbox is its own job, so one broken mailbox doesn't hold up the others.

### Never render someone else's HTML
Emails often come as HTML, and HTML can carry scripts and tracking pixels. We keep the plain-text part. If there's only HTML, we strip it down to its words (`GmailMessage::htmlToText`, with a unit test feeding it a `<script>`). React then shows that text as text, so nothing in an email can run in our app.

## 🔦 Syntax spotlight: the HTTP client (`Http::`) and `Http::fake()`
**What it is:** Laravel's way to call other servers. It wraps Guzzle in a short, chainable syntax.

```php
// app/Support/Gmail/GoogleGmail.php
$response = Http::asForm()->timeout(15)->post(self::TOKEN_URL, [
    'grant_type' => 'authorization_code',
    'code' => $code,
    // …
])->throw();

$page = Http::withToken($accessToken)->get(self::API_URL.'/messages', ['q' => $query])->throw()->json();
```

- `asForm()` sends `key=value&…` like an HTML form (Google's token endpoint wants that). Without it, the client sends JSON.
- `withToken($t)` adds the header `Authorization: Bearer $t`.
- `timeout(15)`: give up after 15 seconds instead of hanging a queue worker forever.
- `throw()` turns a 4xx/5xx answer into an exception. **Without it, a failed request just returns a response object, and your code carries on with an error page as if it were data.**
- `->json('emailAddress')` reads one key from the JSON body.
- `retry([200, 1000], when: …)` tries again after 200 ms, then 1 s, but only for Google's own server errors.

**In tests**, `Http::fake()` intercepts every call, so tests never reach Google:

```php
Http::preventStrayRequests(); // any request without a fake fails the test
Http::fake([
    'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-123', /* … */]),
]);
// … run the code …
Http::assertSent(fn ($request) => $request['code'] === 'one-time-code');
```

The real `GoogleGmail` code runs. Only the network is faked. So the tests check the exact requests we build (the scope, the secret, the search string).

**Relatives:** `Http::pool()` for parallel requests, `Http::sequence()` for "first answer A, then B", and in the browser, `fetch()` (lesson 01's `client-api.ts`).

## Things I hit (worth remembering)

**`firstOrCreate` silently ignored my columns.** The new models use `$guarded = ['*']` (nothing can be mass-assigned, because nothing should come from a request). But `firstOrCreate([...])` *is* mass assignment, so it quietly dropped every column. I switched to `where(...)->first() ?? (new EmailThread)->forceFill(...)`. If a model is fully guarded, the `firstOrNew`, `create` and `update([...])` helpers won't fill it.

**Calling `Http::fake()` twice wipes the request history.** My test faked Gmail, synced, faked again with a new email, synced again, and then found only *one* recorded request. A second `fake()` starts a new recording, and the first fake's answers still win because they were registered first. The fix: fake once, and let the fake read from a property (`$this->mailbox`) that the test changes between syncs.

**The connect endpoint needs a session, and tests don't send one by default.** Sanctum only starts a session for requests from our frontend, which it recognises by the `Referer`. In tests I added `withHeader('Referer', 'http://localhost:3000')`, so the test request looks like the real app.

**"Loading…" forever in a hidden browser tab.** When the preview pane wasn't on screen, the page stayed on its skeleton even though the data had arrived. React waits for the next screen repaint before swapping streamed content in, and hidden tabs don't repaint. Taking a screenshot (which forces a paint) showed the finished page. Nothing was wrong with our code.

## Coming in part 2
- **File any thread by hand**: search your Gmail from the matter page, for conversations the matcher missed (for example, a closed matter).
- **Save an attachment to Documents**: Dr. Patel's PDF straight into the Medical folder, with its fingerprint.
- **New replies to a filed conversation** that don't involve a matter participant (part 1 only fetches messages involving one).

## Your turn
M6's hand-written slice: **"Unfile"** a conversation that was filed on the wrong matter. It's small and looks a lot like `dismiss`, which you can copy from. We'll do it step by step whenever you like. No rush: the M4 "original held at" and the M5 pro bono report are still waiting too.

## Interview questions
- *Explain the OAuth authorization code flow.* The user approves on the provider's page, the provider redirects back with a one-time code, and the server trades the code plus its client secret for an access token (short-lived) and a refresh token (long-lived).
- *What is the `state` parameter for?* It ties the callback to the session that started the login. It stops login CSRF, where an attacker's authorization gets completed in the victim's session.
- *Why access tokens AND refresh tokens?* A leaked access token only works for about an hour. The refresh token is only sent to the provider, together with the client secret, so it's less exposed.
- *How do you store third-party tokens?* Encrypted at rest with the app key, hidden from serialization, deleted (and revoked at the provider) on disconnect.
- *What's data minimisation, and where did you apply it?* Collect only what you need. The sync's search names the addresses we care about, so unrelated emails are never downloaded.
- *How do you test code that calls an external API?* Fake the HTTP layer (`Http::fake()` plus `preventStrayRequests()`), so the real client code runs, and assert on the requests it sent.
