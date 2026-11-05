# Lesson 26 — Security review and a backup-restore drill (M7, part 7)

## Why, in plain English

*(Simplified for understanding. It's not legal advice.)*

A lawyer must make **reasonable efforts** to keep client information confidential (Mass. Rule 1.6(c)), and to keep it **available**: a lost file or a locked-out lawyer can hurt a client as much as a leak. Before real client data goes into the app, we look at it the way an attacker would, and we prove we can get the data back after a disaster.

The full write-up is in **`docs/security-review.md`**; the recovery steps are in **`docs/runbooks/backup-restore.md`**. This lesson explains the ideas behind them.

## What we found and fixed (short version)
1. **Password guessing could dodge the login limit with fake IPs.** Now there's an extra limit per account.
2. **Sign-up and password reset had no rate limit.** Now they do.
3. **"Forgot password" told strangers who has an account.** Now everyone gets the same answer.
4. **Password reset didn't work at all.** There was no page, and the email had no valid link. Now there's "Forgot your password?", the email link works, and resets are audited.
5. An unused file route was switched off.
6. **Safety headers** on every page and API answer.
7. **Patched 11 Symfony advisories** published today, and moved a build-only tool out of production dependencies. Both audits are now clean.
8. A **restore drill script**, run against the 2,000-matter firm: every table came back identical.

Nothing was found that would let one firm see another firm's data, and a new test now checks that for **every** route.

## Concepts

### Think like an attacker: a checklist beats inspiration
Security reviews follow a list so nothing is skipped. We used the areas of the **OWASP Top 10** that matter here:
- broken access control (one firm, or one role, seeing too much);
- injection;
- authentication failures;
- security misconfiguration (headers, debug mode);
- vulnerable dependencies;
- logging.

For each: how could it go wrong here? Is there a test that would notice?

### Rules for *every* route, not just the ones you remembered
`SecurityTest` doesn't test one endpoint. It **loops over all routes**:
- any route that loads a record from the URL must use a firm-scoped model;
- any route without login must be on a short list, each entry with a written reason.

When someone adds a route next year and forgets, the test fails and says exactly what to fix. Like the "every table is exported" test in lesson 23, it guards a *promise*.

### Who is the visitor? `X-Forwarded-For` can lie
Behind proxies, Laravel learns the visitor's IP from the `X-Forwarded-For` header, a list each proxy appends to. We trust every proxy (`TRUSTED_PROXIES=*`, lesson 20), so Laravel believes the **first** address in that list. But the backend's Render address is public, and anyone calling it directly can write anything there:
```
X-Forwarded-For: 1.2.3.4       ← made up; Laravel now thinks the visitor is 1.2.3.4
```
The login limit was "5 tries per email **and IP**", so a new made-up IP each try meant unlimited guesses. Rate limits that matter must also count something the attacker **can't** change; here, the account itself. The proper long-term fix is that only Vercel can reach the backend (on the setup list).

### Account enumeration
"We can't find a user with that email address" sounds helpful. To an attacker it's a free test of "does alison@lawfirm.com use this app?". That makes phishing ("Your Alison Burgess account needs attention…") much more convincing. The fix is to say the **same thing either way**: "If that address has an account, we've sent it a link."

### Security headers, briefly
| Header | Stops |
|---|---|
| `X-Content-Type-Options: nosniff` | the browser "guessing" an uploaded file is a web page and running it |
| `frame-ancestors 'none'` / `X-Frame-Options: DENY` | **clickjacking**: our app hidden in an invisible frame on an attacker's page, tricking a click |
| `Referrer-Policy` | our URLs (`/matters/123`) leaking to other sites when someone clicks a link |
| `Strict-Transport-Security` | ever loading the site over plain `http` again (a café Wi-Fi attacker can't downgrade it) |
| `Cache-Control: no-store` | client data staying in a shared computer's browser cache |

### Backups only count once you've restored one
A backup you've never restored is a hope. A **drill** proves three things:
1. the backup really contains everything;
2. the restore steps work;
3. you know how long it takes.

Our script backs up, restores into a fresh database, then compares **every table's row count and an md5 fingerprint of all its rows**. Matching fingerprints mean the data is identical, not just "about the same size".

Two words from the runbook:
- **Point-in-time recovery (PITR):** Neon records every change, so you can create a copy of the database *as it was at 10:15 this morning*, just before someone deleted the wrong matter.
- **Off-site backup:** a copy at a *different* company. If the provider itself fails, PITR at that provider fails with it.

## 🔦 Syntax spotlight: several rate limits at once
```php
RateLimiter::for('login', function (Request $request) {
    $email = Str::lower((string) $request->input('email'));

    return [
        Limit::perMinute(5)->by($email.'|'.$request->ip()),   // one person mistyping
        Limit::perMinute(10)->by('account|'.$email),           // anyone, any IP, this account
        Limit::perHour(50)->by('account-hour|'.$email),        // slow, patient guessing
    ];
});
```
- Return an **array** of limits, and the request must pass **all** of them.
- `->by(…)` is the "bucket": requests with the same key share a counter. Prefix the keys (`account|`) so different limits never share a bucket by accident.
- `Limit::none()` means "no limit for this request" (we use it so the `auth-forms` limiter only counts the three public forms).

## Your turn
Still waiting from earlier milestones: **"Unfile"** (lesson 18/19). M7's own slice is next: the onboarding checklist.

## Interview questions
- *What's the most important security property of a multi-tenant app, and how do you test it?* Tenant isolation. Enforce it centrally (a global scope) and test it for every route, not one by one.
- *Why isn't IP-based rate limiting enough?* IPs can be shared (an office, mobile networks), rotated, or faked behind trusted proxies. Also limit per account or per resource.
- *What is account enumeration, and how do you prevent it?* Learning which accounts exist from different responses or timings. Give identical answers (and similar timing) for existing and unknown accounts.
- *What's the difference between a backup and a tested restore?* A tested restore proves the backup is complete and usable, and tells you how long recovery takes (the recovery time objective).
- *What's RPO vs RTO?* Recovery Point Objective: how much recent data you can afford to lose (PITR makes it minutes). Recovery Time Objective: how long being down is acceptable.
