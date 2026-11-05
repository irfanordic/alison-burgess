# Lesson 24 — Performance with 2,000 matters (M7, part 5)

## The goal, from the PRD

> **Performance:** Dashboard and matter page load in under 1.5 s on a mid-range phone over 4G for a firm with 2,000 matters. (PRD §11)

A lawyer checks the dashboard on her phone in a courthouse hallway. If it takes 5 seconds she stops trusting it, and a missed deadline is the one thing this app must prevent. So we **measured** it, rather than guessing.

## How we measured
1. **A big fictional firm**: `php artisan perf:seed` creates *Load Test Law Office* with:
   - 2,000 matters (about a quarter open);
   - 4,000 contacts, about 9,000 tasks, 22,000 time entries, 6,500 documents, and deadlines from the real rules.

   Log in as `owner@load.test` / `load-test-password-123`. It refuses to run on staging or production.
2. **The server**: every important endpoint, 5 runs each, recording the time and *how many database queries* it ran.
3. **The phone**: a real browser emulating a Moto G4 (a mid-range phone, 4× slower CPU) on "slow 4G" (1.6 Mbps, 150 ms latency). These are Lighthouse's mobile settings, a deliberately pessimistic version of 4G.

## What we found

**The database was never the problem.** Every page ran a small, fixed number of queries (2 to 10), and the database took 8 to 15 ms of each request. The indexes from earlier milestones (`firm_id, due_on` and friends) were doing their job.

**The dashboard was sending far too much.** With 475 open matters it returned **726 items** in one response:
- 399 overdue;
- 179 in the next 7 days;
- 124 pinned commitment deadlines.

That came to 215 KB of data for a phone to download and draw. Nobody reads 399 overdue rows on a phone.

**Fix:** each section now shows the **first 50**, and the response includes the **real totals** (`counts`). The heading still says "Overdue (399)", and a **Show all 399** link loads the full list when someone wants it (`?all=overdue`).

| | Before | After |
|---|---|---|
| Dashboard data | 215 KB | 52 KB (about 35 KB compressed) |

**Results on the emulated phone** (several runs):

| Page | First visit | Next visit | Target |
|---|---|---|---|
| Dashboard | 1.2–1.45 s | 0.7–0.9 s | < 1.5 s ✅ |
| Matter page | 0.73–0.76 s | 0.7–1.2 s | < 1.5 s ✅ |

These are on a laptop. The real servers add distance (Render is in Singapore for now; see the region note from part 2), and free plans sleep (the first visit after a nap takes about a minute, lesson 20). Before the pilot: move to US servers and re-check with the real phone.

## Guards, so it stays fast
- **Lazy-loading prevention.** On your laptop and in tests, `Model::preventLazyLoading()` turns an N+1 query into an error you see immediately. It found one, in a test, not the app.
- **`test_busy_pages_use_the_same_number_of_queries_however_many_matters_there_are`** counts queries for 7 busy endpoints with 2 matters, then with 10. If anyone later adds an N+1, the second count is bigger and the test fails.
- **The dashboard cap** has its own test, as does `perf:seed` (so the generator doesn't quietly break).

## Concepts

### The N+1 query problem
```php
$tasks = Task::where('due_on', '<=', $horizon)->get();   // 1 query
foreach ($tasks as $task) {
    echo $task->matter->title;                              // +1 query per task!
}
```
With 3 tasks that's 4 queries, so nobody notices. With 400 it's 401 round trips to the database, and the page crawls. The fix is **eager loading**: `->with('matter:id,reference,title')` fetches all the matters in **one** extra query (`where id in (…)`), so it's 2 queries however many tasks there are. This is the most common performance bug in ORM code (code that reads the database through models, like Eloquent), and the first thing to look for.

### Measure first, then fix
We expected the database to be slow. It wasn't. The real cost was the **size of the response** and the **work of drawing it** on a slow phone. Without measuring we might have spent a day on indexes that changed nothing. The order is:
1. reproduce at realistic size;
2. measure (time, queries, bytes);
3. fix the biggest number;
4. measure again;
5. add a guard.

### Show the first page, count the rest
Sending everything "just in case" costs every visit. Sending a sensible first page plus the true total keeps the answer honest ("399") and cheap. It's the same idea as the 5-per-group limit in global search, and as pagination on the list pages.

### "Fast" depends on the device
A laptop on Wi-Fi hides problems: everything feels instant. Throttling the CPU and network in the browser shows what a mid-range phone on mobile data feels like. Chrome DevTools has the same switches (Performance tab → CPU 4× slowdown; Network → Slow 4G). Try it on any page.

## 🔦 Syntax spotlight: eager loading with chosen columns and limits
```php
Matter::query()
    ->with([
        'responsibleUser:id,name',                         // only these columns
        'participants' => fn ($q) => $q->where('role', 'client')->with('contact:id,display_name'),
        'stageChanges' => fn ($q) => $q->latest('id')->limit(1), // newest one per matter
    ])
    ->get();
```
- `'relation:col1,col2'` loads only those columns. Always include `id` (and the foreign key), or Laravel can't match the rows back to their parents.
- A closure filters or sorts the related rows. Nested `->with()` loads relations of relations.
- `->limit(1)` inside an eager load gives one row **per parent**. Laravel uses a window function, `row_number() over (partition by matter_id …)`, to do that in a single query.

## Your turn
Still waiting from earlier milestones: **"Unfile"** (lesson 18/19). M7's own slice comes later (the onboarding checklist).

## Interview questions
- *What's an N+1 query and how do you find and fix it?* A query per row of a list, for related data. Find it with query logging, `preventLazyLoading`, or a test that counts queries at two data sizes. Fix it with eager loading (`with`) or a join.
- *A page is slow. Where do you start?* Reproduce it with realistic data, then measure server time, query count and time, payload size, and client rendering. Fix the largest cost first.
- *Why not just add more indexes?* Indexes help reads that filter or sort on those columns, but they cost writes and space. Add them where measurements show slow queries, not everywhere.
- *What's the difference between server response time and what the user experiences?* The user also waits for network latency and bandwidth, downloading JS and data, and the device rendering. Metrics like LCP (Largest Contentful Paint) capture that.
- *How do you keep performance from regressing?* Automated guards: query-count tests, lazy-loading prevention in development, payload caps, and re-running measurements before releases.
