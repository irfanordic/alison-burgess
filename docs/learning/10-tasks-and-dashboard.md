# Lesson 10 — Tasks and the dashboard (M3, part 2)

## The law behind it, in plain English

*(Simplified for understanding. It's not legal advice.)*

**Deadlines vs tasks.** They look alike (a title and a date) but they're different animals:
- A **deadline** comes from **outside**: a law, a court rule, or a judge's order. Missing it has legal consequences, and nobody can just move it. The app computes it from a rule (lesson 09).
- A **task** comes from **inside** the firm: "call Dr. Patel for the medical certificate", "send Grace the inventory draft". It's a to-do. If it slips, that's a problem, but the firm controls the date.

That's why they're separate tables. Tasks are often the *steps toward* a deadline. In our demo, "Request medical certificate from Dr. Patel" is needed before Elena's guardianship hearing, because the court wants a recent doctor's report.

**Why a lawyer needs this dashboard.** A solo lawyer juggles dozens of open cases, each with its own clock. Before software, that meant a paper diary, sticky notes and memory. The question she asks every morning is *"what will hurt me if I forget it?"* The dashboard answers in four groups:
- **Overdue** (red): already late. Deal with it now, or at least find out why.
- **Today** (amber).
- **Next 7 days**: what's coming, so there are no surprises.
- **Commitment cases** (pinned on top, always): when someone is held in a psychiatric hospital against their will, the law gives them a hearing within days. Our client is waiting in a locked ward. These deadlines show up even when they're further than 7 days away, and **even before the date is known**. "Date missing" on a commitment case means *go get the petition date right now*.

**Whose job is it?** Tasks can be **assigned**: the lawyer can give "order death certificate copies" to the paralegal. Deadlines show **"Other party's deadline"** when the job belongs to someone else (like the guardian's care plan). If the other side misses it, our lawyer may be able to raise that in court.

**Why "today" must be Boston's today.** A deadline is a calendar day where the court is. At 11:30 PM in Boston it's already tomorrow in London (and on our UTC server). If the app used the server's date, a deadline due "today" would show as "1 day overdue" every evening, and lawyers would learn to ignore the red. Then one day the red would be real.

---

## What we built
- **Tasks** on every matter: title, optional due date, optional assignee (only someone in your firm), done / not done. Done tasks fold away under "Done (n)". Adding, editing, ticking off and reopening are all in the audit log.
- **`GET /api/dashboard`**: one request returns `pinned`, `overdue`, `today_items` and `upcoming`, with deadlines and tasks mixed together and sorted by date.
- **The dashboard page** shows those groups, color-coded, each row linking to its matter.
- Demo data: tasks spread across overdue, today, this week and done.

## Concepts

### One shape for two things
Deadlines and tasks are different tables, but the dashboard wants **one list**. So the controller turns each into the **same row shape** (`type`, `title`, `due_on`, `days_until`, `matter`, …), sometimes called a *view model*. The frontend draws one kind of row and doesn't care which table it came from. `type` says "deadline" or "task" for the label.

### The server decides what "today" is
`days_until` is calculated in **Laravel**, in the firm's time zone, and sent to the browser. The browser never calls `new Date()` to decide what's overdue. Two benefits:
1. A phone with the wrong clock or time zone can't mislabel deadlines.
2. React components stay **pure** (lesson 08): the same input gives the same output.

`test_today_is_the_firms_day_not_the_servers` freezes the clock at **11:30 PM in Boston** and checks a task due that day is still "Today". I checked that the test **fails** if the code used the server's date. A test you've never seen fail might not be testing anything.

### IDOR, one more door
`assigned_to` is a user ID sent by the browser. The validation rule checks it against **this firm's memberships**:
```php
Rule::exists('memberships', 'user_id')->where('firm_id', $firmId)
```
Without it, someone could assign a task to a stranger at another firm and learn their name back in the response. (`test_a_task_can_only_be_assigned_to_someone_in_the_firm`.)

### A sneaky bug avoided: "1" is not `true`
To tick off a task the browser sends `{ "done": true }`. Laravel's `boolean` rule accepts `true`, `1`, `"1"`, `"true"`… but **keeps the value as sent**. So `"1" !== true` would say "changed!" every time. `$request->boolean('done')` converts all of those to a real `true`/`false` first. Lesson: **validating** a value and **converting** it are two different steps.

### Server components vs client components (a module boundary)
The deadline status labels ("Needs a date", "Unconfirmed"…) are used by the matter page (a **client** component that runs in the browser) and the dashboard (a **server** component). Anything exported from a `"use client"` file becomes a *client reference* when a server component imports it, which works for components but not for a plain object. So the labels moved to `lib/deadlines.ts`, a neutral file both sides can import. Same for `lib/dates.ts`.

### Indexes follow the questions you ask
The dashboard asks *"this firm's items due on or before date X"*, so `tasks` has an index on `(firm_id, due_on)`. An index is like a book's index: without it the database reads every row to answer the question.

## 🔦 Syntax spotlight: `Arr::only()` and `Arr::except()`

**What it is.** Two helpers that pick keys out of an array: `only` keeps the keys you name, `except` keeps everything *but* them.

```php
// app/Http/Controllers/TaskController.php
use Illuminate\Support\Arr;

Audit::record('task.created', $task,
    after: Arr::only($task->getAttributes(), ['matter_id', 'title', 'due_on', 'assigned_to']));

$task->fill(Arr::except($data, 'done'));   // "done" isn't a column; it's handled separately
```

**Allow-list vs deny-list.** `only` is an **allow-list** (name what's permitted). `except` is a **deny-list** (name what's forbidden). Allow-lists fail safe: if someone adds a sensitive column next year, an `only([...])` audit entry still won't include it, while `except([...])` would start copying it into the audit log forever. So use `only` for anything that leaves the system (audit logs, API output, emails), and `except` for small internal clean-ups like the `fill` above.

**A pattern you'll see in every update:**
```php
$original = $task->getRawOriginal();                    // values before the change
$task->save();
$changed = array_keys(Arr::except($task->getChanges(), ['updated_at']));
Audit::record('task.updated', $task,
    before: Arr::only($original, $changed),            // only what actually changed
    after: Arr::only($task->getAttributes(), $changed));
```

**Close relatives:** `$request->only('title', 'due_on')`, `collect($array)->only([...])`, `Arr::get($array, 'user.name')` (dot notation for nested keys), `Arr::pluck()`.

## A security finding along the way 🔒
While testing, the browser clicked **Log in** before the page's JavaScript had loaded. With no JavaScript, an HTML `<form>` with no `method` attribute submits the old-fashioned way, as a **GET** request. That puts every field **in the URL**:
```
/login?email=lawyer@demo.test&password=demo-password-123
```
URLs end up in browser history, server logs and proxy logs. On a slow phone a real user could trigger this. The fix is small: give auth forms `method="post"`, so even a too-early click never puts a password in the URL. It's proposed as its own small PR, because it has nothing to do with dashboards. **One PR, one purpose** keeps reviews easy.

## Your turn
Still the one from lesson 09: **mark a deadline done**. It now has a **Step 2b**, so done deadlines also leave the dashboard. Start it after this PR is merged.

## Interview questions
- *Why compute "overdue" on the server instead of the browser?* — One source of truth, the right time zone, and pure UI components.
- *What's a view model / DTO?* — An object shaped for what a screen needs, built from one or more database records.
- *What's the difference between validating input and normalizing it?* — Validation decides if it's acceptable; normalization converts it to one canonical form (`"1"` → `true`).
- *Why might an HTML form leak a password into a URL?* — With no `method`, forms default to GET, which puts the fields in the query string.
- *How do you choose a database index?* — Look at the `WHERE` and `ORDER BY` of your most frequent queries, and index those columns, usually tenant first.
