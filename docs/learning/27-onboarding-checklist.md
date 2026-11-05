# Lesson 27 — Your turn: the onboarding checklist (M7, part 8)

This is **M7's "Your turn" slice**: you write the code by hand, and I check each file before you move on. It's the last code piece before the pilot.

## The law behind it, in plain English

*(Simplified for understanding. It's not legal advice.)*

When a lawyer opens a new account in the app, a few things must be set up **before** client work starts. Each one has a reason a lawyer cares about. Here's the story with a fictional lawyer, **Dana Reyes**, who has just signed up her firm.

| Setup step | Why a lawyer cares |
|---|---|
| **Two-factor login** (already on the dashboard) | Dana must make "reasonable efforts" to keep client information confidential (Mass. Rule 1.6(c), lessons 20 and 26). A password alone can be phished. A code from her phone means a stolen password isn't enough. |
| **Set your rates** | A lawyer has to tell the client **how the fee is worked out**: hourly rate, flat fee, or free. Massachusetts wants that told to the client in writing, usually at the start (Rule 1.5(b)), and the fee must be reasonable (Rule 1.5(a)). Dana charges $250 an hour normally and a reduced rate to clients on low incomes (the "sliding scale", lesson 15). If the app doesn't know her rates, every time entry would have the wrong price on it. |
| **Invoice details** | An invoice is a request for money. It has to say clearly **who** is asking, **how much**, **for what**, and **by when**. A client who can't tell who sent a bill or how to pay it doesn't pay it, or disputes it. The address and payment terms Dana enters are printed on every invoice (lesson 16). |
| **Connect Gmail** | Client emails are confidential too. Connecting gives the app **read-only** access, so she can file emails into matters (lessons 18–19). She can disconnect at any time, and the stored keys are deleted straight away. |
| **Open your first matter** | Before taking a case, Dana must check she isn't already working **against** this person, or for someone whose interests clash with theirs. That's the **conflict check** (Rules 1.7 and 1.9, lesson 06). So "open your first matter" really means: run a conflict check, then open the matter and link the check to it. |

**Why a checklist and not a manual?** A new user skips the manual. A checklist on the first screen she sees, which **ticks itself off** as she actually does each thing, gets done. That matters for the pilot: the PRD's first business goal is that the design partner moves **all** her active matters in within 14 days (PRD §3 and §12). She can't do that until her rates and invoice details are in.

---

## What you'll build

The dashboard already has a small **"Get set up"** section: "Two-factor login" (with a Done / To do badge) and "Invite your team". You'll add four more cards. Each one is **Done** or **To do** depending on the firm's real data:

```
 Dashboard page (frontend)
   │  only for people who may change firm settings (the Owner)
   ▼
 GET /api/onboarding ──▶ OnboardingController
                           ├─ rates:          does the firm have an active rate tier?
                           ├─ invoice_details: is the invoice address filled in?
                           ├─ gmail:          has this user connected Gmail?
                           └─ first_matter:   does the firm have any matter?
   ◀── {"data": {"rates": true, "invoice_details": false, "gmail": false, "first_matter": true}}
```

There's **no new table and no migration.** The answers are worked out from data that's already there (see "Concepts").

**Who sees it:** only the **Owner**. Lawyers and paralegals can't change rates or invoice details (PRD §9), so a "To do" card they can't act on would only annoy them. The backend refuses them (403), and the page simply doesn't ask.

## Before you start

1. PR #29 and the PR with this lesson should both be merged first. This slice touches the dashboard page, which PR #29 also changed.
2. Make your branch. In a terminal, in **`~/projects/alison-burgess`** (the project's top folder):
   ```bash
   git switch main
   git pull
   git switch -c feature/onboarding-checklist
   ```
   *Why a fresh branch from `main`:* your "Unfile" branch (`feature/unfile-email`) is a separate piece of work. Keeping each feature on its own branch means each PR shows only that change, and one can be merged without waiting for the other.
3. Make sure Postgres is running (`docker compose up -d` in the same folder).

We'll go **one stop at a time**. After each stop, tell me **"done"** and I'll look at your file before you start the next one.

---

## Stop 1 — The controller (backend)

**File:** create `backend/app/Http/Controllers/OnboardingController.php`.

**Copy the shape from** `backend/app/Http/Controllers/ProBonoReportController.php`, which you wrote in M5. It's the same kind of controller: one class, one `__invoke` method, one route.

Your file needs, in order:
1. `namespace App\Http\Controllers;` and the `use` lines. You'll need `GmailAccount`, `Matter`, `RateTier` (all in `App\Models`), plus `JsonResponse`, `Request` and `Gate`. Copy the last three straight from the pro bono controller.
2. `class OnboardingController extends Controller` with `public function __invoke(Request $request): JsonResponse`.
3. **The lock first:** `Gate::authorize('manage-firm-settings');`. Only abilities listed for a role in `backend/app/Enums/Role.php` pass. The Owner has this one; lawyers and paralegals don't.
4. Two helpful variables: `$user = $request->user();` and `$firm = $user->currentFirm;`.
5. Return the four answers:
   ```php
   return response()->json(['data' => [
       'rates' => RateTier::query()->active()->exists(),
       'invoice_details' => /* your turn */,
       'gmail' => /* your turn */,
       'first_matter' => /* your turn */,
   ]]);
   ```

The first one is done for you. Hints for the other three:
- **`invoice_details`:** the address lives on the firm, in the column `invoice_address`. It's `null` until someone fills it in. Compare with `!== null`.
- **`gmail`:** a `GmailAccount` row belongs to **one user**. Ask for rows `where('user_id', $user->id)`, then `->exists()`.
- **`first_matter`:** the shortest of the four. `Matter::query()->exists()`.

**"Wait, doesn't that find *any* firm's matter?"** No, and it's worth seeing why. `Matter`, `RateTier` and `GmailAccount` all `use BelongsToFirm`. That adds a **global scope**: every query on them gets `where firm_id = <your firm>` added automatically (lesson 01). You'll prove it with a test in Stop 3.

👉 Say **"done"**.

## Stop 2 — The route (backend)

**File:** `backend/routes/api.php`. Two small edits:

1. **The import.** Near the top there's a long, alphabetical list of `use App\Http\Controllers\…;` lines. Add yours between `MemberController` and `PaymentController`, so the list stays in A–Z order.
2. **The route.** Find this line (around line 143):
   ```php
   Route::get('/reports/pro-bono', ProBonoReportController::class);
   ```
   Add one line under it, the same shape: path `/onboarding`, your controller's class.

It sits inside the `Route::middleware('auth:sanctum')->group(...)` block, so only logged-in people can reach it. (`SecurityTest` would fail if you put it outside that block. Lesson 26.)

**Try it.** In the **`backend`** folder:
```bash
php artisan route:list --path=onboarding
```
You should see one line: `GET|HEAD api/onboarding … OnboardingController`. Then start the app, log in as `owner@demo.test`, and open `http://localhost:3000/backend/api/onboarding` in the browser. You'll see the JSON. For each answer, look at the demo data and work out *why* it's `true` or `false`. Then log in as `lawyer@demo.test` and open it again: you should get a 403 "This action is unauthorized".

👉 Say **"done"**.

## Stop 3 — The tests (backend)

**File:** create `backend/tests/Feature/OnboardingTest.php`.

**Copy the top of** `backend/tests/Feature/ProBonoReportTest.php`: the `namespace`, `use RefreshDatabase;`, the private user property and `setUp()`. Then change it:
- Call the property `$owner`, and make it `$this->member(Role::Owner)`.
- Drop the `travelTo(...)` line. Nothing here depends on the date.

Write four tests. Names and what each one checks:

1. **`test_a_lawyer_cant_see_the_checklist`**: copy `test_a_paralegal_cant_see_the_report` from the pro bono test. Change it to a `Role::Lawyer` in the owner's firm and the URL `/api/onboarding`. (Why a lawyer and not a paralegal? Lawyers can see billing, so this proves the lock really is "firm settings", not "billing".)
2. **`test_a_brand_new_firm_has_nothing_done`**: `getJson('/api/onboarding')`, then `->assertOk()->assertExactJson([...])` with all four answers `false`. `assertExactJson` fails if there's an **extra** key too, so it also guards the shape the frontend expects.
3. **`test_each_step_ticks_itself_off`**: set up all four things, then check that each answer is `true` with `->assertJsonPath('data.rates', true)` (and the same for the other three). To set them up, with `$firm = $this->owner->currentFirm;`:
   - **a rate tier:** there's no factory for it, so: `RateTier::forceCreate(['firm_id' => $firm->id, 'name' => 'Standard', 'hourly_rate_cents' => 25000, 'is_default' => true]);`
   - **an invoice address:** `$firm->forceFill(['invoice_address' => '…'])->save();` (any made-up address)
   - **Gmail:** copy the `GmailAccount::forceCreate(...)` line from `backend/tests/Feature/DataExportTest.php` (line 113). Change `$matter->firm_id` to `$firm->id` and `$this->owner->id` stays as it is.
   - **a matter:** `Matter::factory()->for($firm)->create();`
4. **`test_another_firms_matter_doesnt_count`**: make a second owner (`$this->member(Role::Owner)` with no firm makes a **new** firm), give *their* firm a matter, then check that **your** `data.first_matter` is still `false`. This is the tenant-isolation promise, in one test.

**Run them.** In the **`backend`** folder:
```bash
php artisan test --filter=OnboardingTest
```
You want `4 passed`. Then run everything (`php artisan test`) and the style check (`vendor/bin/pint --dirty`), just like CI does.

👉 Say **"done"**, and paste the output if anything is red.

## Stop 4 — The type (frontend)

**File:** `frontend/src/lib/types.ts`. Find `/** Shape of GET /api/dashboard */` (around line 239). **Above** it, add:
```ts
/** Shape of GET /api/onboarding (owners only) */
export type Onboarding = {
  data: { /* four keys, each a boolean */ };
};
```
Fill in the four keys. Use the **exact** names the backend sends (`rates`, `invoice_details`, `gmail`, `first_matter`). A typo here won't crash anything; it will just quietly be `undefined`, and the card will say "To do" forever.

👉 Say **"done"**.

## Stop 5 — The cards (frontend)

**File:** `frontend/src/app/(app)/dashboard/page.tsx`. Four edits, top to bottom.

1. **Imports.** Line 1 imports icons from `lucide-react`. Add `BadgeDollarSign`, `FolderPlus`, `Mail` and `ReceiptText`, keeping the list A–Z. On line 13, add `Onboarding` to the list of types.
2. **Ask the backend, but only as the Owner.** Around line 32 the page loads `me` and the dashboard together with `Promise.all`. We now need `me` *first*, to know whether to ask. Replace that block so it reads like this:
   ```ts
   const me = await getCurrentUser();
   const canManageFirm = me.abilities.includes("manage-firm-settings");
   const [{ data }, onboarding] = await Promise.all([
     backendGet<DashboardData>(/* the same dashboard URL as before */),
     canManageFirm ? backendGet<Onboarding>("/api/onboarding") : null,
   ]);
   const steps = onboarding?.data?.data;
   ```
   - `Promise.all` is happy with a plain `null` in its list; it just passes it through.
   - Why `?.` twice? `onboarding` is `null` for non-owners, and `onboarding.data` is `null` if the request failed. `steps` ends up either the four answers or `undefined`, and the page never crashes.
   - Is waiting for `me` first slower? Barely. `getCurrentUser()` is wrapped in `cache()`, and the layout already called it, so the answer is ready.
3. **The cards.** Find the "Two-factor login" `<SetupCard … />` (its `done=` is around line 80). Right after it, add:
   ```tsx
   {steps && (
     <>
       <SetupCard href="/settings/rates" icon={<BadgeDollarSign className="size-4" />}
         title="Set your rates" description="Your hourly rate, and any reduced or pro bono tiers." done={steps.rates} />
       {/* three more, the same shape */}
     </>
   )}
   ```
   The other three:
   | Title | Link | Icon | `done` |
   |---|---|---|---|
   | Invoice details | `/settings/rates` (the invoice form is on that page) | `ReceiptText` | `steps.invoice_details` |
   | Connect Gmail | `/settings/email` | `Mail` | `steps.gmail` |
   | Open your first matter | `/matters/new` | `FolderPlus` | `steps.first_matter` |

   Write your own one-line descriptions. Short, and say *why* (look at the law table at the top). `<>…</>` is a **fragment**: a wrapper that groups the four cards without adding an extra box to the page.
4. **Try it.** Log in as `owner@demo.test`: six cards. Log in as `lawyer@demo.test`: still just "Two-factor login", exactly as before. Then register a brand-new firm at `/register`: everything says **To do**. Add a rate and watch that card turn **Done** when you come back to the dashboard.

Before you commit, in the **`frontend`** folder:
```bash
pnpm typecheck
```
```bash
pnpm lint
```

👉 Say **"done"**.

## Stretch (optional)

When **all** the setup is done, the section has done its job. Can you hide the whole "Get set up" section once every card is Done? Hint: work out one `allDone` boolean near `steps`, and remember that "Invite your team" has no `done` at all. Decide whether that card should keep the section alive.

## Then: the PR

Commit, push, and open a PR into `main` with a **How to review** list (what to click, what you should see). Ask me to review it. I'll compare it against the tests, not against my own version: different code that passes the same checks is fine.

---

## Concepts

### Work it out, don't store it ("derived state")
We could have added an `onboarding_completed_steps` column and ticked boxes in it. But then it could **disagree with reality**: Dana deletes her only rate tier, and the checklist still says "Done". Instead we ask the real data every time. A value you can always work out from other data shouldn't be stored separately, unless working it out is too slow. Here it's four tiny queries.

### The lock is on the backend; the frontend only hides
`me.abilities` tells the page which buttons to **show**. The real protection is `Gate::authorize(...)` in the controller. Someone could call `/api/onboarding` by hand and skip our page completely, so the backend must say no on its own. Your Stop 3 test proves it does. (`MeController`'s comment says the same thing.)

### "Activation": the moment a new user gets value
Product teams measure how quickly a sign-up does the first useful thing. Here that's opening a real matter with the right rates. A setup checklist is the most common tool for that. Each card links **straight to the page that does it**, so there's no hunting through menus. This feeds the PRD's pilot metrics (§12): "active matters moved into the app within 14 days".

### Tests for promises, not just features
Test 4 doesn't test the checklist so much as the **tenant wall**. Lesson 26's `SecurityTest` checks that every route *uses* a firm-scoped model. Test 4 checks that the *answer* really is scoped. Both matter: one checks the pattern, the other the result.

## 🔦 Syntax spotlight: `->exists()`
**What it is:** asks the database "is there **at least one** row like this?" and gets back `true` or `false`.

```php
Matter::query()->exists();                                         // any matter in my firm?
GmailAccount::query()->where('user_id', $user->id)->exists();      // has this user connected?
RateTier::query()->active()->exists();                             // any tier not archived?
```

**What it does in SQL:** roughly `select exists(select * from "matters" where "firm_id" = 7)`. The database **stops at the first matching row**, and only one `true`/`false` travels back.

**Compare the alternatives:**
| Code | What happens | Use it when |
|---|---|---|
| `->exists()` | DB stops at the first match; returns a bool | you only need yes/no ✅ |
| `->count() > 0` | DB counts **every** match | you need the number |
| `->first() !== null` | fetches a whole row and builds a model | you'll use that row next |
| `->get()->isNotEmpty()` | fetches **all** rows into PHP ❌ | never, just to check |

For a firm with 2,000 matters (lesson 24), `count()` reads all 2,000; `exists()` reads one.

**Relatives:** `->doesntExist()` is the opposite. `$matter->tasks()->exists()` works on relationships too. In validation, the rule `'exists:contacts,id'` asks the same question about a submitted id.

---

## Off-screen: the pilot-day checklist

The code checklist covers what the app can see. These are the things it can't. **Owner: Irfan.**

**Before the design partner logs in**
- [ ] The six items under "Needs setup before real client data" in `docs/security-review.md` (proxies, email sending, US region, backups, APP_KEY in the password manager, provider terms). Real client data waits for all six.
- [ ] `SEED_DEMO_DATA` is **not** `true` on the server she uses. The demo firm's password (`demo-password-123`) is written in this repo, so demo logins must never exist where real data lives.
- [ ] Google: her Gmail address is added as a **test user** on the OAuth consent screen (lesson 18). While the app is in Google's "Testing" mode, Google ends Gmail connections after **7 days**, so she'll need to click "Reconnect" about once a week during the pilot. Tell her in advance, so it doesn't look like a bug.
- [ ] A short written pilot agreement: free during the pilot, what data goes in, who can see it, and that she can export everything and leave at any time (lesson 23). You can technically see her data on the server. Rule 5.3 makes her responsible for the outside help she uses, so promise in writing that you'll only look when fixing a problem.

**On the day (sit with her, about an hour)**
- [ ] **She** registers her firm at `/register`, with her own password from her password manager. Never type her password for her, and never send it by email or chat.
- [ ] Work through the **Get set up** cards together, top to bottom. Turn on two-factor first, and make sure she saves her recovery codes somewhere other than her password manager.
- [ ] Open **one real matter together** with a stopwatch (PRD goal: under 3 minutes). Note where she hesitates. That's your first feedback.

**The first two weeks**
- [ ] **Run both systems side by side.** She keeps her folders and paper calendar as the backup until the app has shown every deadline correctly for two weeks. This is called a **parallel run**, and it's how teams switch systems safely: if the new one gets something wrong, the old one catches it.
- [ ] Move active matters **soonest deadline first**. For each one, check every generated deadline against her own calendar and confirm it (lesson 09).
- [ ] A 15-minute check-in each week: what was slow, what was confusing, what's missing.
- [ ] **Bug reports never contain client names.** Use the matter number (`2026-0003`) in GitHub issues, screenshots and chat. Issues and chat are outside the app's protections.

## Things to watch for (from earlier stops)
- **Run each command in the folder it names.** `php artisan …` only works in `backend`, and `pnpm …` only in `frontend`.
- **Names are case-sensitive.** `OnboardingController` ≠ `onboardingController`. The file name must match the class name exactly, or Laravel won't find it.
- **Copy-paste leftovers.** After copying from the pro bono files, search your new file for `ProBono`, `paralegal` or `pro-bono` that shouldn't be there.

## Interview questions
- *When should you store a value, and when should you compute it?* Compute it when it can be derived cheaply from data you already have. Storing it creates a second source of truth that can drift. Store (or cache) it only when computing is too slow, and then plan how to keep it in sync.
- *Why isn't hiding a button enough for authorization?* The API can be called directly, without your UI. The server must check permissions on every request, and the UI only reflects them.
- *What's the difference between `exists()` and `count()`?* `exists()` lets the database stop at the first match and return a boolean. `count()` must visit every matching row.
- *What is a parallel run, and when would you use one?* Running the old and new systems side by side for a while and comparing them. Use it when switching systems where mistakes are costly (deadlines, money), so the old system catches the new one's errors.
- *What does "activation" mean in product onboarding?* The point where a new user first gets real value from the product. Onboarding flows try to shorten the time to reach it.
