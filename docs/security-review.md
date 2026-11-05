# Security review — M7 (2026-11-04)

Scope: the backend API (Laravel), the frontend (Next.js) and the staging setup, before the pilot. Method: a checklist pass through the OWASP Top 10 areas that matter here, a look at every route, dependency audits, a secret scan of the git history, and tests that keep the important rules true for every route. Lesson 26 explains the ideas.

**Result:** no way found for one firm to read another firm's data. Eight issues fixed in code; six items need setup work before real client data goes in (bottom of this page).

## What was checked

| Area | How | Result |
|---|---|---|
| **One firm seeing another's data** (multi-tenancy) | Every route that loads a record from the URL was checked by a test: the model must be limited to the user's firm, and a URL with two records must check they belong together. | ✅ All 30+ bound models are firm-scoped. New test: `SecurityTest::test_every_record_loaded_from_a_url_is_limited_to_the_users_firm` |
| **Routes without login** | Listed every public route and the reason each is safe; a test fails if a new public route appears. | ✅ 14 public routes, all deliberate (signed links, tokens, health checks) |
| **Permissions** (owner / lawyer / paralegal) | Read every controller and form request. | ✅ Billing, members, exports, audit log, conflicts and deadline confirmation are gated; people can only edit their own time |
| **Injection** (SQL, formulas) | Searched for raw SQL; every fragment uses `?` placeholders. CSV export defuses formulas (lesson 23). | ✅ |
| **XSS** | No `dangerouslySetInnerHTML`; React escapes text; email bodies are shown as text. | ✅ |
| **CSRF / sessions** | Sanctum cookie sessions with CSRF tokens; cookies HttpOnly, SameSite=Lax, Secure on staging; the session id is renewed at login. | ✅ |
| **Login protection** | Rate limits, 2FA, password rules (12+ characters, breached passwords refused in production). | ⚠️→✅ fixed, see 1–3 |
| **Files** | Type and size checked; random storage names; downloads by 5-minute signed links with `nosniff`. | ⚠️→✅ fixed, see 5 |
| **Secrets** | Scanned the whole git history for keys and tokens; `.env` is not committed; Gmail tokens are encrypted in the database. | ✅ None found |
| **Logs** | Log lines hold ids, not names, emails or subjects. | ✅ |
| **Audit log** | Append-only: updating or deleting a row throws. | ✅ |
| **Dependencies** | `composer audit` and `pnpm audit --prod`. | ⚠️→✅ fixed, see 7–8 |
| **Headers** | Checked what the API and pages send. | ⚠️→✅ fixed, see 6 |

## Fixed in this change

| # | Finding | Risk | Fix |
|---|---|---|---|
| 1 | **Password guessing could dodge the login limit with faked IPs.** Laravel trusts every proxy (`TRUSTED_PROXIES=*`) and takes the visitor's IP from `X-Forwarded-For`, which anyone calling the Render address directly can fake. The limit was per email **and** IP. | High (staging is public) | An extra limit per account, whatever the IP: 10 tries a minute, 50 an hour. Trade-off: someone can lock an account out of password login for up to an hour; Google sign-in still works. |
| 2 | **No rate limit on sign-up, "forgot password" or "reset password".** | Medium: fake firms, inbox flooding | 5 a minute per IP and 10 an hour per email address on each form. |
| 3 | **"Forgot password" revealed who has an account** ("We can't find a user with that email address"). | Medium: tells an attacker which lawyers to target | The same answer for every address. |
| 4 | **Password reset didn't actually work**: the backend feature was on, but there was no page, and the email had no valid link. A locked-out lawyer had no way back in. | High for availability | "Forgot your password?" and "Choose a new password" pages; the email links to the frontend; resets are audited. |
| 5 | Laravel's built-in `storage/{path}` file route was switched on for the local disk (signed, but unused). | Low | Switched off. Documents keep using their own signed, audited downloads. |
| 6 | No safety headers. | Medium: clickjacking, MIME sniffing, URLs leaking in referrers, cached client data | API: `nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, a strict CSP on JSON, and `Cache-Control: no-store` for logged-in answers. Pages: `frame-ancestors 'none'`, HSTS, `Referrer-Policy`, `Permissions-Policy`. |
| 7 | 11 Symfony advisories published today (Laravel's foundations; e.g. host header and path tricks). | Medium | Patch update to Symfony 8.1.11 (`composer.lock` only). `composer audit`: clean. |
| 8 | `shadcn` (a command-line tool) was a production dependency, pulling two vulnerable sub-packages (`minimatch`, `deepmerge`). | Low (never runs in the app) | Moved to dev dependencies. `pnpm audit --prod`: clean. |

## Needs setup before real client data (owner: Irfan)

1. **Proxies.** Ideally only Vercel should reach the backend, so `X-Forwarded-For` can be trusted. Options: Render's private networking or IP rules on a paid plan, or a secret header added by a frontend proxy route. Until then, the per-account limit (1) is the safety net.
2. **Email sending on staging.** `MAIL_MAILER` isn't set there, so invitations and password-reset emails are only written to the log. Set up a sender (e.g. Resend's free tier) and its SPF/DKIM records.
3. **US region.** Render runs in Singapore; the PRD and lesson 20 want US regions for client data. Recreate the service in Virginia.
4. **Backups:** see `docs/runbooks/backup-restore.md`: Neon history of at least 7 days, the drill against staging, an off-site copy, and a plan for R2 documents.
5. **APP_KEY** saved in the password manager (needed to read Gmail tokens from any restored backup).
6. **Provider terms.** Read Neon's, Render's, Vercel's and Cloudflare's confidentiality and data-processing terms (Mass. Bar Op. 12-03, lesson 20), and use paid plans where the free ones promise less.

## How to repeat this review
- `php artisan test` (includes `SecurityTest`, which checks every route), `composer audit`, `pnpm audit --prod`, `pnpm a11y`.
- Before launch, consider an outside penetration test. A second pair of eyes finds what the builder misses.
