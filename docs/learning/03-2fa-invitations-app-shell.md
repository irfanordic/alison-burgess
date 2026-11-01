# Lesson 03 — Two-factor settings, invitations, and the app shell

## Part 1 — How you get involved (without slowing down)

You said you feel disconnected. That's normal when someone else types most of the code. Professional teams solve the same problem for new hires with a few habits. From now on we work like this:

| Habit | What you do | Time |
|---|---|---|
| **1. You merge** | Every feature arrives as a pull request. You read it (each PR has a "How to review" list), ask questions, then *you* press Merge. Nothing reaches `main` without you. | 10–15 min per PR |
| **2. Predict, then run** | Before running a test or opening a page, say what you expect. Being wrong is the best moment to learn. | seconds |
| **3. You build one slice** | Each milestone, I leave one small, real piece for you, with tests already written as a safety net. You write the code; I review your PR like a senior would. | 30–90 min |
| **4. Explain it back** | After merging, explain the feature to me in 3–4 sentences. I'll point out gaps. Interviewers do exactly this. | 5 min |
| **5. Break it on purpose** | Delete one line the tests should protect, run them, watch them catch it, put it back. | 5 min |

Over time we flip roles. Today I *drive* (type) and you *navigate* (review). Within a few milestones you drive the smaller features and I navigate. That's **pair programming**, and it's how teams keep quality *and* speed while someone is learning.

**Your first slice is at the end of this lesson: revoking an invitation.**

---

## Part 2 — What we built

### Feature 1: Security settings (`/settings/security`)
A **state machine** on screen: `off → (confirm password) → scan QR → enter code → save recovery codes → on`. The `Step` type at the top of `two-factor-settings.tsx` lists every state, and TypeScript makes sure each one has data it needs (e.g. `scan` must carry the QR code).

**Bug worth remembering — function identity in React.** I first wrote `if (action === enable)`, where `enable` was a function created inside the component. React re-runs the component function on every render, creating a *new* `enable` each time. The function saved before the password prompt came from an older render, so `===` was false and nothing happened. Fix: define actions once at module level and refer to them by name (`"enable"`). Interview phrase: *referential equality*.

**423 Locked → confirm password → retry.** Fortify requires a recently typed password for sensitive actions. The UI catches 423, shows a password box, then retries the original action. This pattern is called **step-up authentication**.

### Feature 2: Invitations
| Concept | Where | Interview phrasing |
|---|---|---|
| Store **hashes** of secret tokens | `Invitation::hashToken()` | "Treat bearer tokens like passwords: store a hash, compare by hashing the input." |
| **Row locking** | `lockForUpdate()` in `AcceptInvitation` | "`SELECT … FOR UPDATE` inside a transaction prevents two requests from accepting the same row (race condition)." |
| **Form Request** | `StoreInvitationRequest` | Validation + authorization in one class, before the controller runs. `after()` runs DB-dependent checks. |
| **API Resource** | `InvitationResource` | An explicit output shape, so internal columns (like `token_hash`) can't leak by accident. |
| **Same response for every bad link** | `PublicInvitationController::invalid()` | Avoids telling attackers which tokens exist. |
| **Open redirect** | `safe-redirect.ts` | Only allow internal paths in `?next=`; reject `//evil.com` and `/\evil.com`. |
| **Deliberate scope bypass** | `findUsableByToken()` | The invitee has no firm yet, so we *explicitly* skip the tenant filter — and the secret token is what authorizes it. Make bypasses loud and rare. |
| **Data providers** | `#[DataProvider('rolesThatCannotInvite')]` | Run one test for many inputs. |

### Feature 3: The app shell
- **Route groups:** `src/app/(app)/` — the brackets mean the folder groups pages under one layout without appearing in the URL.
- **One navigation config** (`lib/navigation.ts`) feeds both the desktop sidebar and the mobile menu. Items with `ability` are hidden for roles that lack it — *for convenience*. The backend still returns 403 (we tested: a lawyer opening `/settings/audit-log` sees "Only firm owners…").
- **`cache()` from React** wraps `getCurrentUser()`, so the sidebar, top bar and page share one `/api/me` call per request.
- **Streaming:** the shell's frame renders instantly; parts that need the logged-in user stream in behind `<Suspense>`. (We saw the raw streamed chunks in the HTML when the browser window was hidden — React swaps them in on the next animation frame, which hidden windows don't run.)
- **Responsive:** below the `md` breakpoint the sidebar hides and a slide-over `Sheet` takes over.

---

## 🔦 Syntax spotlight: route middleware (`auth:sanctum`, `throttle:20,1`)

**What it is.** **Middleware** is code that runs *before* (and sometimes after) your controller, on every request to the routes it's attached to. Think of layers of an onion: the request has to get through each layer to reach the controller in the middle.

```php
// routes/api.php
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', MeController::class);
    Route::post('/invitations', [InvitationController::class, 'store']);
    // …every logged-in route
});

// Public invitation links: no login, but slowed down against guessing.
Route::middleware('throttle:20,1')->group(function () {
    Route::get('/invitations/{token}', [PublicInvitationController::class, 'show']);
});
```

**How to read it.** The text before `:` is the middleware's name, and what comes after are its **parameters**, separated by commas:
- `auth:sanctum` means "the `auth` middleware, using the `sanctum` guard". No valid session cookie or token gets **401**, and the controller never runs.
- `throttle:20,1` means "at most 20 requests per 1 minute" (per user, or per IP address for visitors). Request 21 gets **429 Too Many Requests**.

**Without it:** every controller would need to start with "is anyone logged in?", and the first one somebody forgets becomes a data leak. Putting the check on a whole *group* of routes means a new route inside the group is protected automatically.

**Close relatives:**
- `signed:relative`: the link's signature is the permission (lesson 14).
- **Global middleware** runs on *every* request. For example `ConvertEmptyStringsToNull` (lesson 05) is part of Laravel's default stack. `bootstrap/app.php` is where we adjust that stack (e.g. `statefulApi()` for Sanctum's cookie login).
- `php artisan route:list -v` shows which middleware protects each route. That's a good thing to check when reviewing a PR.

## Part 3 — Your turn: revoke a pending invitation

**Goal:** an owner can cancel a pending invitation from the Team page. The link must stop working immediately.

### Step 0 — Branch
```bash
git switch main && git pull
git switch -c feature/revoke-invitation
```

### Step 1 — Write the failing tests first (red)
Paste these at the end of `backend/tests/Feature/InvitationTest.php` (inside the class), then run them. **Predict:** what status code will they fail with, and why?

```php
public function test_an_owner_can_revoke_a_pending_invitation(): void
{
    $owner = $this->member(Role::Owner);
    [$invitation, $token] = $this->invitation($owner);

    $this->actingAs($owner)->deleteJson("/api/invitations/{$invitation->id}")->assertNoContent();

    $this->assertNotNull($invitation->fresh()->revoked_at);
    $this->getJson("/api/invitations/{$token}")->assertNotFound();
    $this->assertDatabaseHas('audit_logs', ['action' => 'invitation.revoked', 'user_id' => $owner->id]);
}

public function test_only_owners_can_revoke(): void
{
    $owner = $this->member(Role::Owner);
    [$invitation] = $this->invitation($owner);

    $this->actingAs($this->member(Role::Lawyer, $owner->currentFirm))
        ->deleteJson("/api/invitations/{$invitation->id}")
        ->assertForbidden();

    $this->assertNull($invitation->fresh()->revoked_at);
}

public function test_another_firms_invitation_looks_like_it_does_not_exist(): void
{
    [$theirs] = $this->invitation($this->member(Role::Owner));

    $this->actingAs($this->member(Role::Owner))
        ->deleteJson("/api/invitations/{$theirs->id}")
        ->assertNotFound();

    $this->assertNull($theirs->fresh()->revoked_at);
}
```
```bash
cd backend && php artisan test --compact --filter=revoke
```

### Step 2 — Make them pass (green)
1. **Route** in `routes/api.php`, inside the `auth:sanctum` group:
   `Route::delete('/invitations/{invitation}', [InvitationController::class, 'destroy']);`
2. **Controller method** `destroy(Invitation $invitation): Response` in `InvitationController`:
   - `Gate::authorize('manage-members');`
   - inside `DB::transaction(...)`: set `revoked_at` with `forceFill([...])->save()`, then `Audit::record('invitation.revoked', $invitation, …)`
   - `return response()->noContent();`

Hints:
- `{invitation}` in the route + `Invitation $invitation` in the method = **route model binding**: Laravel loads the row for you. Why does the third test (other firm) get 404 *without you writing any check*? (Answer: the `BelongsToFirm` global scope applies to route model binding too.)
- Look at `store()` in the same controller for the audit pattern.

### Step 3 — The button (frontend)
In `frontend/src/app/(app)/settings/members/`, create a small client component `revoke-button.tsx` that calls `send("DELETE", \`/api/invitations/${id}\`)` and then `router.refresh()`. Render it next to each pending invitation in `page.tsx`. Look at `invite-form.tsx` for the pattern.

### Step 4 — Check, commit, PR
```bash
cd backend && vendor/bin/pint && php artisan test --compact
cd ../frontend && pnpm typecheck && pnpm lint
git add -A && git commit -m "Let owners revoke pending invitations"
git push -u origin feature/revoke-invitation
gh pr create --fill
```
Then tell me the PR number — I'll review it like a senior engineer would, line comments and all.

**Stretch:** show a confirmation ("Revoke the invitation for x@y.com?") before revoking.
