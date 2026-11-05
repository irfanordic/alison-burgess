# Lesson 15 — Time tracking (M5, part 1)

## The law behind it, in plain English

*(Simplified for understanding. It's not legal advice.)*

**The billable hour.** Many lawyers charge by the hour, so they need a record of every piece of work: what, for whom, when, and how long. By long tradition they count in **tenths of an hour**: 0.1 h = 6 minutes. A two-minute phone call is written down as 0.1, and an 80-minute meeting as 1.4. That's why the app stores minutes only in steps of 6.

**Rounding has to be honest.** Lawyers must not charge fees that are unreasonable. In Massachusetts that's Rule 1.5 of the Rules of Professional Conduct. Rounding every call *up* to the next 6 minutes is common and accepted. Rounding a 7-minute call up to 30 minutes is not. Clients are usually told the rounding rule in the **engagement letter** (the contract signed at the start). So the rule is a firm setting (Settings → Rates), it's written down, and it applies the same way to everyone.

**Who pays decides what happens to the time.** A matter now has one of five **payer types**:

| Payer type | What it means | Time on it… |
|---|---|---|
| Private — hourly | The client pays for each hour worked. | starts **billable** |
| Private — flat fee | One agreed price for the whole job (e.g. an estate plan). | starts **not billable**, but is still worth logging (see below) |
| Private — flat fee + hourly | A flat price for the main job, plus hourly for extra work (e.g. a flat probate fee plus hourly accounting). | starts **billable** (the hourly part) |
| Court-appointed (CPCS) | The judge appoints the lawyer for someone who can't pay. **CPCS** (Committee for Public Counsel Services, a state agency) pays the lawyer by the hour at its own fixed rate. The client never gets a bill. | starts **billable**, but to CPCS, not the client |
| Pro bono | Free legal work for someone who can't afford a lawyer. | **never** billable |

**Why log time on a flat fee at all?** Two reasons. First, to learn whether the price was right: an estate plan quoted at $2,500 that took 20 hours was really billed at $125/h. Second, if a client ends the relationship halfway through, the lawyer generally has to refund the part of the fee that hasn't been **earned** yet (Mass. Rule 1.16(d)), and the time records help show how much work was actually done.

**Why log pro bono time?** Massachusetts' Rule 6.1 *encourages* (it doesn't require) every lawyer to do some free work for people of limited means each year. Lawyers often want to report those hours, for example to a bar association. So pro bono time is logged like any other time, but the app refuses to ever mark it billable.

**Sliding scale.** Our design partner charges less to clients below an income threshold. That's a **rate tier** ("Reduced — below income threshold"). The app stores only *which tier* the matter uses and *who set it* (the audit log). It never stores the client's actual income, because that's sensitive and billing doesn't need it.

**Time records are evidence.** In a fee dispute, or when a court reviews a lawyer's fee request (common in probate and guardianship), the lawyer may have to show records written *at the time*. Those are called **contemporaneous** records. A record that was quietly changed or deleted later is worth much less. So deleting an entry only hides it, every change is audit-logged, and each entry keeps the rate it was logged at.

---

## What we built
- **A timer** on every matter ("Start timer"). It shows in the top bar on every page, keeps counting through a refresh or a closed laptop, and shows up on your phone too. Stopping it asks what you worked on and logs the time.
- **Manual entries**, typed as hours (`1.3`) or clock time (`1:20`), on the matter page or the new **Time** page.
- **The Time page**: one person's week, day by day, with totals. You can step between weeks and look at a colleague's time.
- **Rate tiers** (Settings → Rates): owners add tiers and pick a default. Each matter can use a tier (Edit matter → Rate tier). New time on that matter is logged at the tier's rate.
- **Rounding rule** (Settings → Rates): up, nearest or down, in 6-minute steps, never below 0.1 h.
- **Two new payer types**: *flat fee + hourly* and *pro bono*.
- **Who sees what**: everyone logs their own time. Owners and lawyers can see rates and amounts and can correct anyone's entry. Paralegals see hours only, never money (PRD §9).
- API: `GET/POST /api/time-entries`, `PUT/DELETE /api/time-entries/{id}`, `GET /api/matters/{id}/time-entries`, `GET/POST/PUT/DELETE /api/timer`, `POST /api/timer/stop`, `GET/POST /api/rate-tiers`, `PUT /api/rate-tiers/{id}`, `POST /api/rate-tiers/{id}/archive`, `PUT /api/settings/time-rounding`.

## Concepts

### Money and time are whole numbers
Computers store decimals like `0.1` approximately, so `0.1 + 0.2` gives `0.30000000000000004`. That's fine for a game and a disaster on a bill. So:
- durations are **whole minutes** (always a multiple of 6),
- rates and amounts are **whole cents**,
- and the maths is done with whole-number division (`intdiv`) only.

`BillableTime::amountCents(6, 12555)` is 0.1 h at $125.55/h = 1255.5 cents. Half a cent can't be charged, so we round **half up** to 1256. Totals add up the *already-rounded* amount of each line, so the total on a bill always equals the sum of the lines a client can check with a calculator. Even the frontend's rate box (`parseMoney`) works on the text, not on floats: `0.29 * 100` is `28.999999999999996` in JavaScript.

### Copy the rate onto the entry (a snapshot)
You could store only `minutes` on an entry and look the rate up from the matter's tier whenever you need it. But then raising the Standard rate from $250 to $300 next January would silently reprice every hour ever logged, including work already billed. So each entry **copies** the rate at the moment it's created (`rate_cents`). Storing a copy on purpose like this is a **snapshot**. `test_raising_a_tiers_rate_leaves_logged_time_at_its_old_rate` proves it. Invoices (part 2) will snapshot their lines the same way.

### A timer that lives on the server
The browser could count seconds itself, but then a refresh, a closed laptop or switching to your phone would lose it. So the server stores only **when it started** (`timers.started_at`), and elapsed time is always "now − started at".

There's one more trap: **clock skew**. Your laptop's clock might be two minutes wrong. If the browser computed "now − started_at" with its own clock, the timer would show the wrong time. So the API sends `elapsed_seconds`, worked out on the server. The browser does `start = (my now) − elapsed` once, then ticks from there (`useRunningTimer` in `lib/timer.ts`).

### Two devices at once (race conditions)
A **race condition** is a bug that only appears when two things happen at nearly the same moment. A timer has two:
- **Start, twice at once** (double-click, or laptop and phone): a **unique index** on `(firm_id, user_id)` in `timers` means the database accepts only one row. The second insert fails, and we answer 409.
- **Stop, twice at once**: both requests could read the timer and both create a time entry, so the client gets billed twice. `stop()` **locks the timer row** (`lockForUpdate`) inside a transaction. The second request waits until the first commits, then finds no timer and gets 409. `test_stopping_twice_logs_the_time_once` checks the sequential case. The lock is what makes the simultaneous case safe too.

### The database as the last line of defense
PHP validation can have bugs. The database adds rules that hold no matter what code runs:
- `CHECK (minutes > 0 AND minutes <= 1440 AND minutes % 6 = 0)` on `time_entries`: an impossible duration can't be saved, ever.
- **Partial unique indexes** on `rate_tiers`: a unique rule that applies only to rows matching a `WHERE`. "One default per firm" is `unique (firm_id) WHERE is_default`. "Names differ among active tiers" is `unique (firm_id, name) WHERE archived_at IS NULL`, so an archived "Reduced" can coexist with a new one.

### Soft deletes
`TimeEntry` uses Laravel's `SoftDeletes`. `$entry->delete()` sets `deleted_at` instead of removing the row, and every normal query skips those rows automatically. The app behaves as if the entry is gone, but the record (and an audit row) remains. This is the "archive, don't delete" rule from PRD §8, done by the framework.

### Hiding a field vs refusing a field
Paralegals must not see rates, and must not change them:
- **Hide** (output): `TimeEntryResource` and `MatterResource` use `$this->when($seesBilling, …)`, so the keys aren't in the JSON at all. Hiding them only in the browser wouldn't work: anyone can open the browser's network tab.
- **Refuse** (input): validation rejects `rate_cents` and `rate_tier_id` from people without `view-billing`.

### Defaults vs rules
"Flat-fee time starts not billable" is a **default**: the lawyer can tick the box. "Pro bono time is never billable" is a **rule**: the API refuses `billable: true`, and moving an entry onto a pro bono matter un-bills it. The frontend mirrors both (`billableByDefault`, `allowsBillableTime`) for a nicer form, but the backend enforces them.

## 🔦 Syntax spotlight: `$this->when()` in API Resources

**What it is.** API Resources (`app/Http/Resources/*Resource.php`) decide exactly what JSON a model turns into. `when()` includes a key **only if** a condition is true. Otherwise the key isn't in the JSON at all.

```php
// app/Http/Resources/TimeEntryResource.php
return [
    'id' => $this->id,
    'hours' => BillableTime::hours($this->minutes),
    'rate_cents' => $this->when($seesBilling, $this->rate_cents),
    'amount_cents' => $this->when($seesBilling, fn () => $this->amountCents()),   // closure: only computed if needed
    'matter' => $this->whenLoaded('matter', fn () => ['id' => $this->matter->id, 'title' => $this->matter->title]),
];
```

**How it works.**
- `when($condition, $value)`: if false, the key is **removed**. It isn't set to `null`, it's gone, so a paralegal's JSON has no `rate_cents` key to find.
- Pass a **closure** (`fn () => …`) when the value costs something to compute. It only runs if the condition is true.
- `whenLoaded('relation', …)`: include the relation only if the controller eager-loaded it (`->with('matter')`). Without this, touching `$this->matter` would quietly run one extra query per row (the N+1 problem from lesson 07).

**`$this->id` inside a resource** means "the model's `id`". The resource passes property reads through to the model. The `@mixin TimeEntry` comment at the top tells your editor that, so autocomplete works.

**Close relatives:** `mergeWhen($condition, [...])` (add several keys at once), `TimeEntryResource::collection($entries)` (a list), `->response()->setStatusCode(201)` (a "Created" answer), and `whenNotNull($value)`.

## Things I hit (worth remembering)

**`prohibited` lets an empty value through.** I first wrote the "only billing may send `rate_tier_id`" rule with Laravel's `prohibited`. A test showed that a paralegal sending `rate_tier_id: null` *passed* validation and cleared the matter's tier. `prohibited` means "missing **or empty**", and null counts as empty. The fix is `missing` (the key must not be sent at all). It's a good example of why tests send hostile input, not just the happy path.

**The page that wouldn't show.** In my browser check, the Time page sat on "Loading…" even though the server had sent the full page. The clue was that the sidebar was stuck too, and the sidebar code hadn't changed. The browser pane was hidden, so it never painted a frame, and React waits for a frame before revealing streamed content. Before blaming your code, check whether things you *didn't* touch are broken in the same way.

**I wiped the local database.** To load the new demo data I ran `php artisan migrate:fresh --seed`. That command **drops every table** and rebuilds from scratch, so anything you'd created locally was gone. It was all fictional, but I should have warned you first. Safer habits: `php artisan migrate` (runs only new migrations, keeps your data), and `migrate:fresh` only when you mean "start over". Never point it at a database you care about. In production it's unthinkable.

## Not in this part
- **Invoices** (part 2): expenses and pass-through costs, flat-fee lines, invoice PDFs, numbering per firm. Once time is on an invoice it will be **locked** (not editable or deletable). That needs a new `invoice_id` column, added by a *new* migration.
- **Payments and accounts receivable** (part 3), and the CPCS time export (P1-6).
- **Per-person rates** (PRD F6 says "default from user/matter"). Today the rate comes from the matter's tier, then the firm default.
- Pausing a timer, and "stop this one and start that one" in a single click.
- **Open question 12** (how tiers are decided: which income measure, per client or per matter) is still open. The design doesn't depend on the answer: tiers are just named rates, and the matter stores which one applies.

## Your turn: Pro bono hours report 📝

**Goal (PRD F7):** *"time on pro bono matters is logged and reported (hours per period)."* The logging works. Build the report.

Branch `feature/pro-bono-report`, then a PR for me to review. (Your M4 "Original held at" PR is still open as well, and you can do these in either order.)

1. **Route**: `GET /api/reports/pro-bono?from=2026-01-01&to=2026-12-31`, inside the `auth:sanctum` group. Default: 1 January to 31 December of the current year (use `BusinessDate::today()`).
2. **Controller**: a single-action controller (`php artisan make:controller ProBonoReportController --invokable --no-interaction`). Allow only people with `view-billing` (`Gate::authorize`). Validate `from`/`to` like `TimeEntryController::index` does.
3. **Query**: time entries whose matter is `pro_bono`, with `worked_on` between the dates, summed per matter. Hint: `TimeEntry::query()->whereHas('matter', fn ($q) => $q->where('payer_type', PayerType::ProBono))`. Then group with `selectRaw('matter_id, sum(minutes) as minutes')->groupBy('matter_id')`, or load the entries and use collection `groupBy`. Return `{ data: [{ matter: {id, reference, title}, minutes, hours }], total: { minutes, hours }, from, to }`. Use `BillableTime::hours()`.
4. **Tests** (`tests/Feature/ProBonoReportTest.php`):
   - only pro bono matters count (an hourly matter's time is left out);
   - entries outside the period are left out;
   - **deleted entries are left out** (think about why this works without any extra code);
   - another firm's pro bono time is left out;
   - a paralegal gets 403.
5. **Frontend (stretch)**: a small card on the Time page for people with `view-billing`: "Pro bono this year: 12.4 h", listing the matters.

Run `php artisan test --compact tests/Feature/ProBonoReportTest.php` and `vendor/bin/pint --dirty` before pushing.

## Interview questions
- *How do you store money?* — As integers in the smallest unit (cents), never floats. Round once, at a defined step, with a defined rule, and make totals the sum of rounded lines.
- *Why copy a price onto an order line instead of joining to the product?* — Prices change. The line must keep the price that applied when it was created (a deliberate snapshot).
- *How would you build a timer that works across devices?* — Store the start time on the server, compute elapsed on read, and send elapsed seconds rather than trusting the client's clock.
- *Two requests try to stop the same timer at once. What happens?* — Without care, double billing. Lock the row in a transaction (or use a unique constraint / conditional delete) so only one wins.
- *Where should "paralegals can't see rates" be enforced?* — On the server, in what the API returns and accepts. The UI hiding it is only convenience.
- *What's a soft delete, and when would you not use one?* — A flag or timestamp that hides a row instead of removing it. Use it for records with legal or financial meaning. Don't use it where data must truly be erased (e.g. a privacy deletion request), or where unique constraints would clash with hidden rows.
