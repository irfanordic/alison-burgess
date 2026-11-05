# Lesson 07 — Matters and participants (M1, part 3)

## Your two questions from last time

**Why does the conflict search include archived contacts?** A lawyer's duty of loyalty and confidentiality to a client **continues after the case ends** (Mass. Rule 1.9). If Elena was a client in 2026 and her son Daniel wants to sue her over the same estate in 2028, the firm can't take his case — it would be using what Elena told them in confidence against her. "Archived" means *finished*, not *forgotten*, so the search must still find her.

**What is a snapshot, and which results?** The *results* are the list of matches a conflict check found. A *snapshot* is like a photo: it shows how things were at that moment, even if they change later. We save the matches as they were when the lawyer decided, so the record can prove what they knew then — instead of recomputing from today's (possibly renamed or archived) contacts, which would silently rewrite history.

---

## What we built
- **Matters** with a human number (`2026-0003`), practice area, who pays, responsible lawyer, docket number, optional linked conflict check, open/closed with a reason.
- **Participants**: contacts attached to a matter **with a role**. One person can have several roles (Elena: *client* and *respondent*).
- **"One person across the years"**: a contact's page lists every matter and role; conflict results show each match's roles.

## Concepts

### Race conditions in sequential numbers
Two people open matters at the same moment. Both read "the last number is 6", both pick 7 → duplicate. Fix in two layers:
1. `SELECT … FOR UPDATE` on the firm's row (`lockForUpdate()`): the second request **waits** until the first one has saved.
2. A **unique index** on `(firm_id, year, sequence)`: if anything slips through, the database refuses the duplicate.
Interview line: *"Application checks are not enough under concurrency; use a lock or a unique constraint — ideally both."*

### IDOR (Insecure Direct Object Reference)
The request says `client_contact_id: 5`. If we only checked "contact 5 exists", a user could attach **another firm's** contact by guessing IDs. Every ID from the request is validated **within the current firm**:
```php
Rule::exists('contacts', 'id')->where('firm_id', $firmId)->whereNull('archived_at')
```
Tests prove it (`test_another_firms_contact_cannot_be_used_as_the_client`).

### Scoped route bindings
`DELETE /matters/1/participants/99` — `->scopeBindings()` makes Laravel load participant 99 **through** matter 1, so it can't remove a participant of a different matter.

### Business rules belong in the backend
"A matter needs at least one client" is enforced by the API (422), not just by hiding a button.

### Two bugs the tests caught
- **Database default vs. model**: the `status` column defaults to `'open'` in Postgres, but the freshly created PHP object said `null` until re-read. Fix: `protected $attributes = ['status' => 'open']`.
- **Enum vs. string**: Eloquent returned an *enum object*; comparing it to the string `'clear'` with `===` is always false. Compare enum to enum.

### N+1 queries (for real this time)
The matters list shows each matter's client and lawyer. Loading them one by one = 1 query for the list + 2 per row. `->with(['participants…', 'responsibleUser'])` loads all of them in **3 queries total**, whatever the page size.

### Time zones and "today"
- **Storage**: timestamps in **UTC** (industry standard).
- **Legal dates** (opened on, deadlines): the calendar day **where the lawyer is**. At 9 PM in Boston, UTC is already tomorrow. `BusinessDate::today()` uses `America/New_York` (config `app.business_timezone`), tested with a frozen clock at 10:30 PM Boston time.
- **Displaying date-only values**: `new Date("2026-10-29")` is midnight **UTC**; shown in Boston that's Oct 28, 8 PM. Format with `timeZone: "UTC"`.
- **Flaky tests**: tests that compared against UTC `now()` would pass by day and fail at night. A flaky test is worse than none — people learn to ignore red.

### Frontend: search-as-you-type done right
- **Debounce**: wait 250 ms after typing stops before calling the API.
- **Stale responses**: if "Ri" answers after "Riv", the old answer must not win. `AbortController` cancels the previous request when the query changes.
- **No `setState` directly in an effect** (the React linter caught it): update state in event handlers; use effects to sync with the outside world.

## 🔦 Syntax spotlight: `->when()` for optional filters

**What it is.** A way to add a condition to a query *only if* something is true, without breaking the query chain with `if` statements.

```php
// app/Http/Controllers/MatterController.php — GET /api/matters?status=closed&practice_area=probate&q=rivera
Matter::query()
    ->when($status !== 'all', fn ($query) => $query->where('status', $status))
    ->when($request->filled('practice_area'), fn ($query) => $query->where('practice_area', $request->input('practice_area')))
    ->when($request->filled('q'), fn ($query) => $query->search($request->string('q')->trim()))
    ->orderByDesc('opened_on')
    ->paginate(25);
```

**How it works.** `when($condition, $callback)`: if `$condition` is truthy, Laravel calls `$callback` with the query, and the callback adds its `where`. If not, nothing happens. Either way you get the same query back, so the chain continues.

**The same without `when()`:**
```php
$query = Matter::query();
if ($status !== 'all') { $query->where('status', $status); }
if ($request->filled('practice_area')) { $query->where(...); }
$matters = $query->orderByDesc('opened_on')->paginate(25);
```
Same result, just noisier. With five filters, `when()` reads like a list.

**Close relatives:**
- `when($cond, $then, $otherwise)`: a third argument runs when the condition is false.
- `unless($cond, $callback)`: the opposite.
- `$request->filled('x')`: present *and* not empty (`has('x')` is true even for an empty string).
- Collections have `when()` too.

## Interview questions
- *How do you generate gap-free sequential numbers safely?* — Lock + unique constraint (or a dedicated sequence table updated atomically).
- *What is IDOR and how do you prevent it?* — Accessing objects by guessed IDs; always scope lookups/validation to the current user's tenant.
- *What's the N+1 problem?* — One query per row for related data; fix with eager loading.
- *How should a global app handle dates?* — Store UTC; convert for display; compute business dates in the relevant local time zone.
- *What is debouncing?* — Delaying an action until input has paused, to avoid flooding a server.
