# Lesson 01 — Login, firms, roles and the audit log

What we built in M0 part 2, the syntax you met along the way, and the backend concepts interviewers ask about. Every example is from this repo, so you can open the file and see it in context.

---

## 1. The big picture

```
 Browser ──► Next.js (localhost:3000) ──/backend/*──► Laravel (localhost:8000) ──► Postgres
   │              │  rewrite = reverse proxy              │
   │              └─ server pages call Laravel directly,  ├─ Fortify: login, 2FA, password reset
   │                 forwarding the visitor's cookies     ├─ Sanctum: cookie sessions for our SPA
   └─ holds 2 cookies:                                     ├─ Gates: what each role may do
      • session (HttpOnly — JS can't read it)              ├─ FirmScope: which firm's rows you see
      • XSRF-TOKEN (JS reads it, sends it back as a header)└─ Audit: append-only history
```

**Rule of the codebase:** the frontend is for *showing*; the backend is for *deciding*. The UI hides buttons a paralegal can't use, but the real protection is the 403 the API returns.

---

## 2. PHP & Laravel syntax you saw

| Syntax | Example from our code | Meaning |
|---|---|---|
| `namespace` / `use` | `namespace App\Models;` `use App\Enums\Role;` | Folders for classes; `use` imports a class name so you can write `Role` instead of `\App\Enums\Role`. |
| Backed enum | `enum Role: string { case Owner = 'owner'; … }` (`app/Enums/Role.php`) | A fixed set of allowed values, each stored as a string in the DB. Typos become errors instead of bugs. |
| `match` | `return match ($this) { self::Owner => …, self::Lawyer => … };` | Like `switch`, but returns a value, compares strictly, and errors if no case matches. |
| Named arguments | `Audit::record('firm.created', $firm, after: [...], actor: $user)` | Skip optional parameters and say which one you mean. Reads like a sentence. |
| Null-safe `?->` | `Auth::user()?->current_firm_id` | "If there's no user, give me `null` instead of crashing." |
| `??` and `??=` | `$actor ??= Auth::user();` | "Use the right side if the left is null" / "assign only if null". |
| Arrow function | `fn (User $user) => $user->currentRole()?->allows($ability) ?? false` | One-expression function that automatically sees outer variables. |
| Closure with `use` | `DB::transaction(function () use ($input) { … })` | Multi-line anonymous function; `use` lists outer variables it may read. |
| Trait | `trait BelongsToFirm` then `use BelongsToFirm;` inside a class | Copy-paste-at-compile-time: share methods between classes without inheritance. |
| Interface | `class FirmScope implements Scope` | A contract: "this class promises to have an `apply()` method". |
| Attributes | `#[Fillable(['name'])]` | Metadata on a class. Here: which fields may be mass-assigned from input. |
| Nullable types | `public function currentRole(): ?Role` | Returns a `Role` or `null`. |
| Nowdoc | `DB::unprepared(<<<'SQL' … SQL);` | Multi-line string with no variable interpolation — safe for raw SQL. |
| Destructuring | `foreach ($people as [$name, $email, $role])` | Unpack an array into variables. |

### Eloquent (Laravel's ORM) — "rows as objects"

```php
// Relationships (app/Models/User.php)
public function memberships(): HasMany      { return $this->hasMany(Membership::class); }
public function currentFirm(): BelongsTo    { return $this->belongsTo(Firm::class, 'current_firm_id'); }
public function firms(): BelongsToMany      { return $this->belongsToMany(Firm::class, 'memberships')->withPivot('role'); }

$user->load('memberships', 'currentFirm');  // eager-load: 1 query per relation, not 1 per row
AuditLog::query()->with('user:id,name')->latest('id')->paginate(50);
AuditLog::withoutGlobalScopes()->count();   // deliberately bypass the tenant filter (tests/admin only)
```

- **Casts** (`'role' => Role::class`, `'before' => 'array'`) convert DB values to PHP types and back.
- **Model events** (`static::creating(...)`, `static::updating(...)`) run code automatically around saves.
- **Global scopes** add a `WHERE` to every query on a model — that's how tenancy works here.

### Migrations — version control for the database

```php
Schema::create('memberships', function (Blueprint $table) {
    $table->id();
    $table->foreignId('firm_id')->constrained()->restrictOnDelete(); // FK to firms.id
    $table->string('role', 20);
    $table->unique(['firm_id', 'user_id']);                          // one membership per pair
});
```

`up()` applies, `down()` undoes. Always test both (`migrate:rollback`, then `migrate`).

### Artisan cheat sheet

```bash
php artisan migrate               # apply new migrations
php artisan migrate:rollback      # undo the last batch
php artisan migrate:fresh --seed  # drop everything, rebuild, load demo data (dev only!)
php artisan test                  # run the test suite
php artisan route:list            # every URL the app answers
php artisan event:list            # which listeners handle which events
php artisan tinker                # interactive PHP shell with the app loaded
vendor/bin/pint                   # auto-format PHP code
```

---

## 3. TypeScript / React / Next.js syntax you saw

| Syntax | Example | Meaning |
|---|---|---|
| `"use client"` | top of `login-form.tsx` | This component runs in the browser (can use state, clicks). Without it, components run on the **server**. |
| Async server component | `async function Dashboard() { const me = await getCurrentUser(); … }` | Fetch data directly while rendering on the server. |
| `<Suspense fallback=…>` | `dashboard/page.tsx` | Show a placeholder while the async part streams in. |
| Union types | `type Role = "owner" \| "lawyer" \| "paralegal"` | A value may only be one of these strings. |
| Discriminated union | `ApiResult = { ok: true; data } \| { ok: false; errors }` | Check `result.ok` and TypeScript knows which fields exist. |
| Generics | `useState<Step>("password")`, `send<{ two_factor: boolean }>(…)` | "This box holds this type." |
| Optional chaining / nullish | `me.firm?.name ?? "No firm selected"` | Same idea as PHP's `?->` and `??`. |
| Spread | `{ ...init, headers: { ...init.headers } }` | Copy an object and override some fields. |
| `import "server-only"` | `lib/server-api.ts` | Build error if this file is ever imported into browser code. |

---

## 4. Concepts interviewers ask about

### Authentication vs authorization
- **Authentication** = *who are you?* (login). Failure → **401 Unauthorized**.
- **Authorization** = *what may you do?* (gates). Failure → **403 Forbidden**.
- Here: Fortify + Sanctum authenticate; `Gate::authorize('view-audit-log')` authorizes.

### Sessions vs tokens (JWT)
- **Session**: server stores state; browser holds a random session ID in a cookie. Easy to revoke (delete the session). Our choice — best for a first-party web app.
- **JWT**: signed token containing claims; server stores nothing. Good for many independent services and mobile apps, but **hard to revoke before expiry**, and storing it in `localStorage` exposes it to XSS.
- *Interview line:* "For a first-party SPA I'd use HttpOnly cookie sessions; tokens fit third-party or mobile clients."

### Cookie flags
- `HttpOnly` — JavaScript can't read it (protects the session from XSS).
- `Secure` — only sent over HTTPS (set in production).
- `SameSite=Lax` — not sent on most cross-site requests (first CSRF defense).

### CSRF (Cross-Site Request Forgery)
An evil site makes *your* browser send a request to *our* site — with your cookies attached. Defense: Laravel sets an `XSRF-TOKEN` cookie; our code reads it and sends it back as the `X-XSRF-TOKEN` header (`lib/client-api.ts`). The evil site can trigger requests but **can't read our cookies**, so it can't produce the header → **419**.

### XSS (Cross-Site Scripting)
Attacker gets their JavaScript to run on our page. React escapes text by default; HttpOnly keeps the session cookie out of reach even if XSS happens. Never use `dangerouslySetInnerHTML` with user input.

### CORS and the same-origin policy
Browsers block JS on origin A from reading responses from origin B unless B allows it (CORS headers). We avoid the whole problem: the browser only talks to `localhost:3000`, and Next.js forwards `/backend/*` to Laravel (a **reverse proxy**).

### Password storage
**Hash, never encrypt.** Laravel uses bcrypt: one-way, salted (same password → different hash per user), and deliberately slow so guessing billions is impractical. Our rules: ≥ 12 characters; in production also reject passwords found in data breaches.

### Brute force and rate limiting
5 login attempts per minute per email+IP, then **429 Too Many Requests** (`FortifyServiceProvider`). Tested in `LoginTest`.

### User enumeration
Login errors say "these credentials do not match" — never "no such email". Otherwise attackers learn which emails have accounts.

### How TOTP two-factor works
1. On setup, server and authenticator app share a **secret** (via QR code).
2. Every 30 seconds both compute `code = HMAC(secret, current_time / 30)` → 6 digits.
3. Server compares. No network needed between phone and server.
4. **Replay protection:** a code that was already accepted is rejected (our test proves it).
5. **Recovery codes:** single-use backups if the phone is lost.

### Multi-tenancy strategies
| Strategy | Isolation | Cost / complexity |
|---|---|---|
| **Shared tables + `firm_id`** (ours) | Enforced by app code | Cheapest, simplest to run |
| Schema per tenant | Stronger | Migrations run per tenant |
| Database per tenant | Strongest | Most expensive to operate |

We made the shared approach safer with a **fail-closed** global scope: no current firm → the query returns *nothing*, not *everything*. A future step can add Postgres **Row-Level Security** as a second lock.

### RBAC and least privilege
**Role-Based Access Control:** permissions attach to roles (Owner, Lawyer, Paralegal), users get roles. **Least privilege:** give each role only what it needs — paralegals get no financial or admin abilities. The whole matrix lives in one place (`Role::abilities()`).

### Transactions and ACID
Sign-up writes a firm, a user, a membership and two audit rows inside `DB::transaction(...)`. **Atomicity** — all or nothing: if any step fails, nothing is saved, so you never get a user without a firm. (ACID = Atomicity, Consistency, Isolation, Durability.)

### Defense in depth
Several independent locks. The audit log is protected by (1) the model refusing updates and (2) a **Postgres trigger** refusing `UPDATE`/`DELETE` even from raw SQL.

### Idempotency
Running something twice has the same effect as once. Our bug: `migrate:fresh` drops tables but not functions, so `CREATE FUNCTION` failed the second time. Fix: `CREATE OR REPLACE FUNCTION`.

### HTTP status codes we use
| Code | Meaning | Where |
|---|---|---|
| 200 / 201 / 204 | OK / Created / OK, no body | login, register, logout |
| 401 | Not logged in | `/api/me` as guest |
| 403 | Logged in, not allowed | paralegal → audit log |
| 419 | CSRF token missing/expired | Laravel-specific |
| 422 | Validation failed | wrong password, short password |
| 423 | Locked — confirm password first | enabling 2FA |
| 429 | Too many requests | 6th login attempt |
| 503 | Service unavailable | `/api/health` when the DB is down |

### Testing
- **Feature tests** call real endpoints (`postJson('/auth/login', …)`) and assert the response *and* the database. Most of our tests are these.
- We test against **Postgres**, not SQLite, because the trigger and `jsonb` are Postgres features — test what you ship.
- **Factories** create fake data (`User::factory()->create()`); `RefreshDatabase` resets the DB for every test.
- Good tests read as specifications: `test_a_firm_never_sees_another_firms_entries`.

### The N+1 query problem (preview)
Listing 50 audit logs and then fetching each one's user separately = 1 + 50 queries. `->with('user:id,name')` loads all users in **one** extra query. Interviewers love this one.

### Configuration and secrets
`.env` holds secrets and is never committed; `.env.example` documents what's needed. `APP_DEBUG=true` shows stack traces — fine locally, **dangerous in production** (it leaks file paths and internals).

---

## 🔦 Syntax spotlight: `Gate::authorize()`

**What it is.** The one-line permission check at the top of a controller method: "may this user do this? If not, stop here."

```php
// app/Providers/AppServiceProvider.php: define each rule once, by name
foreach (Role::ABILITIES as $ability) {
    Gate::define($ability, fn (User $user) => $user->currentRole()?->allows($ability) ?? false);
}

// app/Http/Controllers/AuditLogController.php: check it at the door
public function index(Request $request)
{
    Gate::authorize('view-audit-log');
    // …only owners get past this line
}
```

**How it works.** A **gate** is a named yes/no question about the logged-in user. `Gate::define('name', fn)` registers the question. `Gate::authorize('name')` asks it, and if the answer is no it throws an `AuthorizationException`, which Laravel turns into a **403** response (`{"message": "This action is unauthorized."}`). The rest of the method never runs.

**Without it:** hiding the "Audit log" link in the sidebar doesn't protect anything. Anyone logged in could still type the API URL. The gate is the real lock. The frontend's `abilities` list only decides which buttons to show.

**Close relatives:**
| You write | You get |
|---|---|
| `Gate::authorize('x')` | throws → 403 (use at the top of a controller method) |
| `Gate::allows('x')` / `Gate::denies('x')` | `true`/`false`, for an `if` |
| `$user->can('x')` | the same as `allows`, called on a user (used in `TimeEntryResource`, lesson 15) |
| `abort_unless($condition, 403)` | a one-off check that isn't a named gate (e.g. "is this your own entry?") |
| Policies (`php artisan make:policy`) | gates grouped per model ("can update *this* matter"). We haven't needed them yet. |

**Where else:** `ReminderSettingsController`, `DeadlineController::confirm`, `RateTierController`.

## 5. Try it yourself

1. Log in as each demo user (see `backend/database/seeders/DatabaseSeeder.php`) and compare the dashboards.
2. In the browser console while logged in as the paralegal, run
   `await fetch('/backend/api/audit-logs', {headers: {Accept: 'application/json'}}).then(r => r.status)` → `403`.
3. Break something on purpose: in `FirmScope`, delete the `whereRaw('1 = 0')` branch and run `php artisan test`. Which test catches it? Put it back.
4. Open `tests/Feature/AuditLogTest.php` and explain each test in one sentence.
