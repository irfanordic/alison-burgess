# Lesson 09 — The deadline engine (M3, part 1)

M3 is big, so it's split into four parts:
1. **The engine** (this one): holidays, the day counter, rules stored as data, deadlines on the matter page.
2. Tasks + the dashboard (Overdue · Today · Next 7 days).
3. Reminders (email + in-app, run by the scheduler).
4. Calendar view.

## The law behind it, in plain English

*(Simplified for understanding. It's not legal advice, and every rule still has to be checked by a Massachusetts lawyer.)*

**What's a legal deadline?** Laws and court rules say *"you must do X within N days of Y."* Miss one and the consequences can be serious: a client loses a right, a case is thrown out, or the lawyer gets a malpractice claim (sued for doing the job badly). Calendar mistakes are one of the most common reasons lawyers get sued. That's why this feature matters more than almost anything else in the app.

**How to read a citation.** "G.L. c.123 §7(c)" means *Massachusetts General Laws, chapter 123, section 7, part (c)*. Chapter 123 is the mental-health law. "Mass. R. Civ. P. 6(a)" is *Rule 6(a) of the Massachusetts Rules of Civil Procedure*, the rule that says how to count days.

**The practice areas, using our fictional clients:**

- **Mental health (civil commitment).** A hospital can ask a court to keep someone in the hospital against their will because of mental illness. The hospital's written request is a **petition**; the day it's handed in is the day it's **filed**. The person held (our client, Jordan Avery) has a right to a quick hearing in front of a judge. By law, that hearing must begin within **5 business days** of the filing, unless the person's own lawyer asks for more time. Someone's freedom depends on it, so these deadlines get pinned to the top of the dashboard.
  - *Recommitment* is when the hospital asks to extend the time someone is held. It has its own timeline.
- **Guardianship.** When an adult can't make their own decisions (for example, advanced dementia), a court can appoint a **guardian** to decide for them. Our firm *defends* the person (Elena Rivera) against a guardianship she may not need. If a guardian is appointed, the court's order is the **decree**. The guardian then has to file a **care plan** (form MPC 821) within 60 days. That's the *guardian's* job, not ours, which is why the deadline is marked "Other party's deadline". We still track it so we notice if it's missed.
- **Probate.** When someone dies, probate is the court process for paying their debts and passing on what they owned. The person in charge is the **personal representative** (often called the executor), like Grace Okafor for her late father. Along the way:
  - **Notice to heirs:** in *informal* probate (the simpler, paperwork-only route), family members who would inherit must be told at least **7 days before** the filing. That's why some rules count *backwards*.
  - **Publication:** a notice must be published (for example in a newspaper) within a set time after the personal representative is appointed.
  - **Objections:** the court sets a **return date**, a deadline for anyone who objects (say, to a will). If someone objects, they must follow up with a sworn written statement of their reasons (an affidavit) within a set time.

**Business days vs calendar days.** "5 business days" skips weekends and court holidays. "30 days" (calendar days) counts every day, but if the last one falls when the court is closed, you get until the next day it's open. The day of the event itself never counts: file on Monday, and Tuesday is day 1.

**Why "unconfirmed"?** Software can be wrong, and the lawyer is the one responsible to the court and the client. So the app *proposes* a date and the lawyer *confirms* it. That's the professional's sign-off.

## What we built
- **Court holidays** for Massachusetts, 2025–2030, written out as data (`holidays` table).
- **`DeadlineCalculator`**: counts business or calendar days the way courts do.
- **Deadline rules as data**: six MA starter rules per firm (PRD §7), each with a trigger date, an offset, calendar or business days, a holiday calendar, an owner (*us* / *other party*) and a source citation.
- **Key dates** on a matter ("Petition filed", "Return date"…). Deadlines are counted from these.
- **Deadlines** on the matter page, each showing its rule, source, inputs and every skipped day, plus a status:
  *Needs a date → Unconfirmed → Confirmed*. A confirmed deadline becomes *Needs review* if its trigger date changes later.
- Lawyers and owners **confirm** deadlines. They may **adjust** the date, but must say why, and it goes in the audit log. Paralegals can enter dates but can't confirm.

Try it: log in as `lawyer@demo.test` and open **Commitment defense — Jordan Avery**. Change "Petition filed" to Nov 6, 2026 and look at "How this was calculated".

## Concepts

### Rules as data, not code
A rule like *"5 business days after the petition, G.L. c.123 §7(c)"* is a **row in a table**, not an `if` statement. Fixing a wrong offset or adding a new rule doesn't need a developer or a deploy, and the app can always show *which* rule produced a date. The code only knows **how to count**. The rules say **what** to count.

### How courts count days (Mass. R. Civ. P. 6(a))
- The trigger day **doesn't count**. Petition filed Friday → Monday is day 1.
- **Business days** skip Saturdays, Sundays and court holidays.
- **Calendar days** count everything, but if the last day falls on a weekend or holiday it moves to the next business day.
- For "**N days before**" (send notice 7 days before filing), we move **earlier** instead. Arriving late would break the rule, so earlier is the safe direction.

### Pure functions are easy to test
`DeadlineCalculator` gets its holidays passed in and never touches the database. So we can test 14 tricky cases (year boundary, Christmas on a Friday, a Sunday holiday observed on Monday, February…) in **under 0.1 s** with a **data provider**: one test method fed a table of inputs and expected answers.

**True story from this PR:** I counted one case by hand and got the skipped days wrong (I forgot the first weekend). The code was right; the test caught *me*. That's the whole point of this feature: humans miscount under pressure, computers don't.

### Fail closed, again
If a deadline lands in **2031** and 2031's holidays aren't loaded, the engine **refuses** instead of guessing. It shows *"Court holidays for MA 2031 aren't loaded yet"*, not a date. A wrong date that *looks* right is the worst outcome for a deadline tool. An honest "I can't" is safe.

### Snapshots, again
Each deadline **copies** its rule's parameters when it's created. If the owner edits a rule later, existing deadlines don't silently move. There's a test for this: `test_editing_a_rule_does_not_change_existing_deadlines`.

### Human in the loop
The computer proposes; the lawyer decides. A computed deadline is *Unconfirmed* until a lawyer confirms it. If the trigger date changes **after** confirming, we **don't** quietly move the date the lawyer approved. We flag it *Needs review* and show both dates. Automation that overrides a professional's decision without telling them is how deadlines get missed.

### Idempotency: safe to run twice
Moving a matter Appointment → Accounting → Appointment must not create the "Publish notice" deadline twice. Two layers:
1. `createOrFirst` tries to insert, and if the row already exists it returns that row.
2. A **unique index** on `(matter_id, deadline_rule_id)` is the last line of defense (the same "lock + unique constraint" idea as matter numbers).

## 🔦 Syntax spotlight: `CarbonImmutable` (date maths without surprises)

**What it is.** Carbon is PHP's go-to date library (Laravel's `now()` returns one). `CarbonImmutable` is the version whose dates **never change in place**: every change gives you a *new* date.

```php
// app/Support/DeadlineCalculator.php
$date = CarbonImmutable::createFromFormat('!Y-m-d', $triggerDate);  // "!" = no time part, midnight
$date = $date->addDays($offsetDays);   // assign the result: the old $date is untouched
```

**The bug it prevents.** With the ordinary (mutable) `Carbon`:
```php
$filed = Carbon::parse('2026-11-02');
$hearing = $filed->addDays(5);   // ❌ changes $filed too! Both are now Nov 7
```
`$hearing` and `$filed` are the *same object*, and `addDays` moved it. In a deadline engine that means a trigger date silently shifting while you compute something else from it. With `CarbonImmutable`, `$filed` stays Nov 2 and `addDays` returns a new object.

**Rule:** with immutable dates, always **assign the result** (`$date = $date->addDays(1)`). Calling `$date->addDays(1);` on its own line does nothing useful.

**Handy methods:** `addDays()`, `subDays()`, `startOfWeek()`, `isWeekend()`, `diffInDays($other, false)` (`false` keeps the sign, so overdue dates come out negative), `toDateString()` (`"2026-11-02"`), `setTimezone('America/New_York')`.

**In tests:** `$this->travelTo('2026-11-04 15:00:00')` freezes "now", so date logic gives the same answer every day the tests run.

## ⚠️ Before this ships to the design partner
PRD §13 lists open questions 3 and 4, which block shipping (not building):
- **Every starter rule is unverified.** The UI shows "Rule not yet verified" on each deadline. A Massachusetts lawyer must check each one against the current statute or rule. Recommitment (14 days: calendar or business?) is flagged in its own citation.
- **Holidays on a Saturday** (July 4, 2026; Christmas 2027): do MA courts close the Friday before? If so, add those Fridays to the holidays table. It's a one-line data change.
- **Suffolk County** closes on Evacuation Day and Bunker Hill Day. The `jurisdiction` column is ready for `MA-SUFFOLK`.

---

## Your turn: mark a deadline done

**Goal:** anyone in the firm can mark a deadline done (the notice was sent, the hearing happened). The dashboard in part 2 will hide done deadlines, so this is the piece it needs.

### Step 0 — Branch (after this PR is merged)
```bash
git switch main && git pull
git switch -c feature/complete-deadline
```

### Step 1 — Failing tests first (red)
Paste these at the end of `backend/tests/Feature/DeadlineTest.php` (inside the class). **Predict** each failure before you run them: which status code, and why?

```php
public function test_anyone_in_the_firm_can_mark_a_deadline_done(): void
{
    $matter = $this->matter();
    $this->putJson("/api/matters/{$matter->id}/key-dates/petition_filed", ['date' => '2026-11-06']);
    $deadline = $this->commitmentDeadline($matter);
    $paralegal = $this->member(Role::Paralegal, $this->lawyer->currentFirm);

    $this->actingAs($paralegal)
        ->postJson("/api/deadlines/{$deadline->id}/complete")
        ->assertOk()
        ->assertJsonPath('data.status', 'done')
        ->assertJsonPath('data.completed_by', $paralegal->name);

    $this->assertDatabaseHas('audit_logs', ['action' => 'deadline.completed', 'subject_id' => $deadline->id, 'user_id' => $paralegal->id]);
}

public function test_a_deadline_without_a_date_cannot_be_marked_done(): void
{
    $matter = $this->matter();

    $this->postJson("/api/deadlines/{$this->commitmentDeadline($matter)->id}/complete")->assertConflict();
}

public function test_another_firms_deadline_cannot_be_marked_done(): void
{
    $theirs = $this->matter(user: $this->member(Role::Owner));
    $deadline = Deadline::withoutGlobalScopes()->where('matter_id', $theirs->id)->sole();

    $this->postJson("/api/deadlines/{$deadline->id}/complete")->assertNotFound();
}
```
```bash
cd backend && php artisan test --compact --filter=done
```

### Step 2 — Make them pass (green)
1. **Migration**: `php artisan make:migration add_completed_to_deadlines_table`. Add `completed_at` (`timestampTz`, nullable) and `completed_by` (nullable foreign key to `users`, `nullOnDelete`). Write `down()` too.
2. **Model** (`Deadline.php`): add `STATUS_DONE = 'done'`, cast `completed_at`, and make `status()` return *done* **first** in the `match`. Why first? Add a `completer()` relation like `confirmer()`.
3. **Resource**: add `completed_at` and `completed_by` (look at how `confirmed_by` uses `whenLoaded`).
4. **Route + controller**: `POST /deadlines/{deadline}/complete` → `DeadlineController@complete`. Copy the shape of `confirm()`: a 409 when `due_on` is null, then a transaction that saves and calls `Audit::record('deadline.completed', …)`. No `Gate` needed. Why not?

### Step 2b — Done deadlines leave the dashboard (added in part 2)
The dashboard (lesson 10) can't hide done deadlines yet, because "done" doesn't exist until you build it. Add this test to `backend/tests/Feature/DashboardTest.php`:

```php
public function test_done_deadlines_leave_the_dashboard(): void
{
    $probate = $this->matter(PracticeArea::Probate);
    $this->keyDate($probate, TriggerDate::ReturnDate, '2026-10-09'); // due Mon Nov 9: "upcoming"
    $probate->deadlines()->sole()->forceFill(['completed_at' => now()])->save();

    $this->getJson('/api/dashboard')->assertJsonPath('upcoming', []);
}
```
Then make it pass with **one line** in `DashboardController`: the deadlines query needs the same filter the tasks query already has. Does that also take done deadlines off the pinned list? Should it?

**Reminders too (added in part 3):** `SendDueReminders` (in `app/Actions/`) would still remind people about a done deadline. Add the same one-line filter to its deadlines query, and copy `test_done_tasks_and_closed_matters_are_left_alone` in `ReminderTest.php` into a version for a done deadline.

### Step 3 — The button (frontend)
In `deadlines-panel.tsx`, add `"done"` to `DeadlineStatus` in `lib/types.ts` and to `statusBadge`. Show a **Mark done** button on deadlines that have a date and aren't done (use `editable`, not `canConfirm`). On success, call `onChange(result.data.data)`, the same as `ConfirmControls`.

### Step 4 — Check, commit, PR
```bash
cd backend && vendor/bin/pint && php artisan test --compact
cd ../frontend && pnpm typecheck && pnpm lint
git add -A && git commit -m "Let users mark deadlines done"
git push -u origin feature/complete-deadline
gh pr create --fill
```
Tell me the PR number and I'll review it.

**Think about it (put your answer in the PR description):** the petition date changes *after* a deadline is marked done. Should `ApplyDeadlineRules::recalculate()` flag it *Needs review*, or leave it alone? There's no single right answer. Argue for one.

---

## Interview questions
- *Why store business rules as data instead of code?* — They can change without a deploy, non-developers can maintain them, and every result can point to the rule that made it.
- *What's a pure function and why do testers love it?* — Same input, same output, no side effects (no database, clock or network), so tests are fast and exhaustive.
- *What does "fail closed" mean for a calculation?* — When an input is missing, refuse and say so instead of returning a plausible-looking guess.
- *What is idempotency?* — Doing an operation twice has the same effect as doing it once. Here: re-entering a stage doesn't duplicate deadlines.
- *How do you keep a human in control of automated decisions?* — The system proposes, a person confirms, later changes are flagged instead of applied silently, and overrides need a reason that gets logged.
