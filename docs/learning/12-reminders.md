# Lesson 12 — Reminders (M3, part 3)

## The law behind it, in plain English

*(Simplified for understanding. It's not legal advice.)*

**Why lawyers need reminders, not just a list.** A dashboard only helps if you open it. A lawyer spends whole days in court or at a hospital meeting a client. Reminders come to *her*: a red number on the bell and an email. That way a deadline reaches her even on a day she never opens the app.

**Why 7 days, 1 day and on the day?** Each one gives a different kind of warning:
- **7 days before:** time to *prepare*. Book the medical expert, draft the affidavit, call the client.
- **1 day before:** a *last check*: is everything filed, is the hearing still on?
- **On the day:** the "don't forget" alarm.

Every firm works differently, so the owner can change these days (Settings → Reminders). A busy probate practice might want 30 and 14 days for long tasks like publishing a notice.

**Who gets reminded?** The person who would be blamed if it's missed:
- A **deadline** reminds the matter's **responsible lawyer**. The lawyer answers to the court, so it goes to her even when a paralegal does the work.
- A **task** reminds the person **assigned** to it.
- If nobody is responsible, **every owner and lawyer** is reminded. Better that two people hear about it than nobody. Paralegals aren't in this fallback group, because they can't confirm deadlines (PRD §9).

**Privacy in emails.** Client matters are **confidential**. Lawyers have a professional duty not to reveal them (in Massachusetts, Rule 1.6 of the Rules of Professional Conduct). An email **subject line** shows up on a locked phone screen, in notification pop-ups and in shared inboxes. So the subject says only *"Due in 4 days: deadline on matter 2026-0003"*. The client's name is inside the email, which you only see after unlocking. The same thinking applies to **logs**: if an email fails, we log the reminder's *number*, never the client's name.

**Never overstate the time left.** If a deadline appears when it's already only 4 days away, the reminder must say **"Due in 4 days"**, not "Due in 7 days" just because it belongs to the 7-day reminder. I made exactly this mistake and caught it by reading a real email from the demo data. More below.

---

## What we built
- **`reminders:send`**: a command that finds deadlines and open tasks coming up, creates reminders for the right people, and queues an email for each.
- **The scheduler** runs it every hour from 7 AM to 7 PM, Boston time.
- **`SendReminderEmail`**: a queued job. It tries 3 times, waiting 1 minute and then 5 minutes between tries, and logs a critical error if all attempts fail.
- **The bell** in the top bar: a red count, a list of reminders, click to open the matter, and "Mark all read".
- **Settings → Reminders**: everyone can see the reminder days; owners can change them. Changes are audit-logged.

Try it locally:
```bash
cd backend
php artisan reminders:send
php artisan queue:work --stop-when-empty
```
The first command creates the reminders; the second sends the emails. Locally, emails are written to `storage/logs/laravel.log` instead of being sent (`MAIL_MAILER=log`).

## Concepts

### The scheduler and the queue (two different things)
- The **scheduler** is an alarm clock: "run `reminders:send` every hour". In production one process runs `php artisan schedule:work` (or a system cron job calls `schedule:run` every minute).
- The **queue** is an outbox: jobs wait in the `jobs` table, and a separate **worker** process (`php artisan queue:work`) picks them up.

Why not send the emails directly inside the command? If the email provider is slow or down, the command would hang or crash halfway, and the people later in the list would get nothing. With a queue, the command finishes quickly, and each email succeeds, retries or fails **on its own**.

**In production you need both processes running**, the scheduler and the worker. Forgetting the worker is a classic outage: everything *looks* fine, but the jobs pile up and no email is ever sent. (This is why the PRD says the backend host needs "a long-running queue worker".)

### Idempotency, the main idea of this part
*Idempotent* means "doing it twice has the same effect as doing it once". The job runs **every hour**, so it **must** be idempotent, or people would get 12 emails a day. Two layers:
1. **A unique index** on (person, deadline or task, which reminder, due date). The second hourly run tries to create the same reminder, the database refuses, and `createOrFirst` returns the existing row. No new row means no new email.
2. **The email job checks `emailed_at`** before sending. If a job sends the email and then crashes before recording it, the retry could send it twice. Checking first makes that very unlikely.

A gotcha: Postgres normally treats empty values (NULL) as all *different*. A reminder has a deadline **or** a task, so the other column is always empty, and the unique index would never match. `NULLS NOT DISTINCT` tells Postgres to treat empty as equal. One line, and without it the whole idempotency idea quietly fails.

### Windows, not exact days (self-healing)
The naive rule is *"send the 7-day reminder when it's exactly 7 days before"*. But if the server was down that day, or the deadline was created 4 days out, that reminder is **never** sent. Instead each reminder day opens a **window**: the 7-day window covers 7 down to 2 days away. Any run inside the window sends it once. That makes the system **self-healing**: a missed run is caught up by the next one. `ReminderWindow` is a small pure function, so it's easy to test (`ReminderWindowTest`).

### Queue workers have no logged-in user (again)
Lesson 08's lesson again: the tenant scope fails closed when nobody is logged in. The reminder command and the email job run without a user, so every query says `withoutGlobalScopes()->where('firm_id', …)`. The tests even caught this in **a test**: `$reminder->matter` came back empty after a logged-out run. The code was right; the test had to look past the scope too.

### Reading real output beats trusting green tests
All tests passed. Then I ran the job on the demo data and **read the email**: "Due in 7 days" for something due in 4. The tests checked the *window* was 7, which was correct, but nobody had asked what the *sentence* should say. The fix counts the real days from today, and there's now a test for it (`test_the_label_says_the_real_days_left_not_the_window`). Lesson: **look at what users will actually see**, not just at what you thought to test.

### "Fail loudly, but leak nothing"
`SendReminderEmail::failed()` runs when all retries are used up. It logs at **critical** level, which an alerting tool like Sentry (planned) turns into a message to us. The log contains `reminder_id` and the **type** of error only. The error *message* might contain an email address or a name, so it's left out on purpose.

---

## 🔦 Syntax spotlight: queued jobs (`implements ShouldQueue`, `::dispatch()`)

**What it is.** A **job** is a small class that does one piece of work *later*, in a background worker, instead of during the web request.

```php
// app/Jobs/SendReminderEmail.php
class SendReminderEmail implements ShouldQueue    // "run me on the queue, not right now"
{
    use Queueable;

    public int $tries = 3;               // try up to 3 times
    public array $backoff = [60, 300];   // wait 1 min, then 5 min, between tries

    public function __construct(public int $reminderId) {}   // what the job needs, saved with it

    public function handle(): void { /* send the email */ }

    public function failed(?Throwable $exception): void { /* all tries failed: log loudly */ }
}

// app/Actions/SendDueReminders.php
SendReminderEmail::dispatch($reminder->id);   // put it on the queue and move on
```

**How it works.** `dispatch()` saves the job (its class and constructor values) as a row in the `jobs` table and returns immediately. A separate process, `php artisan queue:work`, picks up rows one by one and calls `handle()`. If `handle()` throws, the job goes back on the queue until `$tries` runs out, and then `failed()` runs.

**Why bother:** sending email can take seconds or fail outright. Done during a request, a slow mail provider makes the page slow, and a failure loses the email. On a queue it retries by itself and never blocks anyone.

**Pass IDs, not whole objects** (`$reminderId`). The job might run minutes later, so it should load fresh data then. Keeping client details out of the job row matters too.

**Close relatives:** the **scheduler** (`Schedule::command('reminders:send')…` in `routes/console.php`) decides *when* to run things, and the queue decides *where* they run. `Queue::fake()` plus `Queue::assertPushed(SendReminderEmail::class)` test a dispatch without sending anything.

## Git: resolving a merge conflict (what happened to PR #12)

**What happened.** PR #13 (loading states) was merged into `main` while PR #12 was open. Both added a new function at the **end of** `dashboard/page.tsx`. Git merges line by line. When both sides change the *same lines*, it stops and asks a human.

**Steps:**
1. Get the latest `main` and merge it into **your** branch:
   ```bash
   git switch feature/tasks-dashboard
   git fetch
   git merge origin/main
   ```
2. Git lists the conflicted files. Open each one and find the markers:
   ```
   <<<<<<< HEAD
   your version
   =======
   main's version
   >>>>>>> origin/main
   ```
3. **Understand both sides before editing.** `git log origin/main -- <file>` shows which PR made the other change. Ask what each side was trying to do. Then pick one of:
   - keep both (our case: two different new functions),
   - keep one side,
   - write a blend (two edits to the same line).
4. Delete all three marker lines and make sure none are left: `grep -rn "^<<<<<<<" .`
5. **Run all the checks again**: tests, typecheck, lint, build. A clean auto-merge only means the *text* combined. For example, if one side renamed a function and the other side added a call to the old name, Git merges it without complaint and the build breaks.
6. Commit and push:
   ```bash
   git add -A
   git commit
   git push
   ```
   The PR updates by itself, and CI runs on the merged code.

**Why merge `main` into your branch, not the other way round?** The fix happens where CI checks it and a reviewer sees it, and `main` only ever receives reviewed code.

**Avoiding conflicts:** keep PRs small and short-lived, merge `main` into long-running branches often, and avoid big formatting-only changes in files other people are editing.

GitHub's **Resolve conflicts** button does steps 2–4 in the browser. It's fine for tiny conflicts, but it can't run your tests.

---

## Your turn
Still "mark a deadline done" (lesson 09). Step 2b now also says to stop reminders for done deadlines: the same one-line filter in `SendDueReminders`.

## Interview questions
- *What's the difference between a scheduler and a queue?* — A scheduler decides **when** work starts; a queue holds work so separate workers can do it **reliably, with retries**.
- *How do you stop a job that runs hourly from emailing people every hour?* — Make it idempotent: record what was sent behind a unique constraint, and check before sending.
- *Why might a unique index not stop duplicates in Postgres?* — NULLs are distinct by default. Use `NULLS NOT DISTINCT` or partial indexes.
- *What's "self-healing" job design?* — Each run works out what *should* have happened so far and does what's missing, so a skipped run is caught up by the next.
- *What should a failure log contain in an app with confidential data?* — Identifiers and error types: enough to investigate, nothing that reveals client information.
