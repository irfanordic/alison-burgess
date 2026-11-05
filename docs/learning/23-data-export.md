# Lesson 23 — Exporting all the firm's data (M7, part 4)

## Why a law firm needs this

*(Simplified for understanding. It's not legal advice.)*

**The client file belongs to the client, and the firm is responsible for it.** If Alison changes software, retires, or a client asks for their whole file, she must be able to get everything out, not just what our screens happen to show. The Massachusetts Bar's cloud-storage opinion (lesson 20) expects lawyers to be able to get their data **back** from a provider. The PRD writes it down as **portability: a full data export at any time (F9).**

Two things follow:
- **Only owners** can export. A full export is every client's file at once, so it uses the `export-firm-data` permission we created back in M0. The request and every download go into the audit log.
- **The ZIP is itself confidential.** We say so in the README and on the page, the download link expires after 5 minutes, and we delete the ZIP from our storage after 7 days.

---

## What we built
- **Settings → Export data** (owners only): an **Export everything** button and a list of recent exports with their status.
- A **background job** builds the ZIP:
  - `README.txt` explains what's inside and how to read it.
  - `data/*.csv` has one CSV per table with every row of this firm. Archived, closed, voided and deleted rows are included.
  - `files/<matter reference>/…` has every version of every document. `document_versions.csv` says which file is which and holds each file's SHA-256 fingerprint.
- Left out on purpose: passwords, two-factor secrets, Gmail tokens and invitation links.
- **Download** asks for a 5-minute signed link (audited), the same way document downloads work.
- `exports:prune` deletes ZIPs older than 7 days. It runs daily on a normal server, and on staging the 15-minute cron call runs it too.
- One export at a time. A second click while one is being prepared gets a polite "already in progress".

## Try it locally
Exports are built by the queue, so run a worker in a second terminal:
```bash
php artisan migrate
php artisan queue:work
```
Log in as `owner@demo.test` and open **Settings → Export data**. Click **Export everything**; after a few seconds it says **Ready**. Download it, unzip, and open `data/matters.csv` in a spreadsheet.

On staging there's no always-on worker: the GitHub timer works through the queue every 15 minutes. So an export there can take up to about 15 minutes to show **Ready**. The page checks by itself.

## Concepts

### Why a background job (again)
Copying every document out of R2 and zipping it can take minutes. A web request that long would time out (Vercel and Render both give up), and the owner would be staring at a spinner. So the click only **creates a row** (`status = queued`) and **queues a job**. The page checks `GET /api/exports` every 5 seconds until the row says `ready`. That pattern of "accept now, do it later, poll for the result" is how most big exports and reports work.

### "Claiming" a job so it can't run twice
The database queue has a safety net. If a job hasn't finished after `retry_after` seconds (90 for us), it assumes the worker died and hands the job to another worker. A big export might really take longer than 90 seconds, and then two workers would build it at the same time. So the job starts with a single SQL statement:
```sql
update data_exports set status = 'running' where id = ? and status = 'queued'
```
Postgres runs that one statement atomically, so only **one** worker gets "1 row updated". The other gets 0 and stops. A test runs the job twice to check this.

### Reading big tables without running out of memory
`->lazyById(1000)` reads 1,000 rows, writes them to the CSV, then asks for "the next 1,000 with an id bigger than the last one". This is called **keyset pagination**. It stays fast however big the table gets, unlike `OFFSET 50000`, which makes the database count past 50,000 rows first. Memory stays flat, whether the firm has 100 rows or 100,000.

### CSV injection
Spreadsheets treat a cell starting with `=`, `+`, `-` or `@` as a **formula**. Imagine a contact named `=HYPERLINK("http://evil.test","Click")`, typed into a form by anyone. It would become a live link, or worse, when the owner opens the export in Excel. So such cells get an apostrophe in front (`'=HYPERLINK(…)`), which spreadsheets show as plain text. The README explains the apostrophe. A test checks this.

### A test that keeps the export complete
`test_every_firm_owned_table_is_exported` asks Postgres for every table with a `firm_id` column and compares the list with the export's. When someone adds a new firm table next year and forgets the export, that test fails and tells them. A test like this guards a *promise* ("full export") rather than one feature.

## 🔦 Syntax spotlight: `try … finally`
**What it is:** code in `finally` runs whether the `try` part succeeds **or** throws an error.

```php
$workDir = storage_path('app/private/tmp/export-…');
File::ensureDirectoryExists($workDir);

try {
    // write CSVs, copy documents, build the ZIP, upload it…
} finally {
    File::deleteDirectory($workDir); // always: success, error, anything
}
```

**Why here:** the temporary folder holds copies of client documents. If the upload fails halfway, we still must not leave those copies lying around on the server. Without `finally`, an error would skip the clean-up line.

**Relatives:** `catch (SomeException $e)` handles an error. You can have `try / catch / finally` together. We don't catch here: the error still bubbles up, so the queue marks the job failed (`failed()` then sets the friendly message).

## Your turn
Still waiting from earlier milestones: **"Unfile"** (lesson 18/19). M7's own slice comes later (the onboarding checklist).

## Interview questions
- *How would you build an export of millions of rows?* In a background job, stream rows with keyset pagination into files, compress them, store the result, then notify the user or let them poll. Never in the web request.
- *What's CSV/formula injection and how do you prevent it?* Cells starting with `= + - @` run as formulas in spreadsheets. Prefix them with `'` (or a tab) when exporting untrusted text.
- *A queued job may run more than once. How do you make it safe?* Make it idempotent, or claim the work atomically (a conditional `UPDATE … WHERE status = 'queued'`, or a lock) so duplicates exit early.
- *Why give download links a short expiry?* A leaked link (browser history, a forwarded email, server logs) stops working quickly, and every link minted is audited.
- *OFFSET vs keyset pagination?* OFFSET makes the database walk past all skipped rows, so it gets slower the deeper you go. Keyset (`WHERE id > last_id ORDER BY id LIMIT n`) uses the index and stays fast.
