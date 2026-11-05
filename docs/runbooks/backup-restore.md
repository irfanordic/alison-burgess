# Runbook — backups and restoring them

**When to use this:** someone deleted or broke data and we need it back; the database provider has an outage; or the twice-a-year restore drill.
**Who:** the firm's developer (today: Irfan). The firm owner should know this document exists.

The PRD (§11) requires *automated daily backups with point-in-time recovery* and *a restore tested before launch*. This page is how we meet both.

## What holds the firm's data

| What | Where | Backed up how |
|---|---|---|
| Database: matters, contacts, deadlines, time, invoices, audit log | **Neon** Postgres | Neon keeps a running history (point-in-time restore). Plus the export ZIP (Settings → Export data). |
| Document files | **Cloudflare R2** bucket | ⚠️ R2 keeps **one copy** and has no restore history. See "Documents" below. |
| Gmail tokens, sessions | inside the database | Restored with it. Tokens can always be re-made by reconnecting Gmail. |
| Secrets (APP_KEY, keys) | Render / Vercel settings, and your password manager | ⚠️ **APP_KEY must be kept safe.** Without it, encrypted columns (Gmail tokens) in a restored backup can't be read. |

## A. Undo a mistake: restore the database to a moment in time (Neon)

Neon calls this a **restore** or **branch from a point in time**. It doesn't overwrite anything until you choose to.

1. Find **when** it went wrong. The audit log (Settings → Audit log) shows who changed what, and when. Pick a time just **before** the mistake.
2. Neon console → your project → **Branches** → **Create branch**.
   - Parent: `main` (production) or your staging branch.
   - **Point in time**: the time from step 1. Neon shows times in UTC; Boston is UTC−5 (UTC−4 in summer).
   - Name: `restore-2026-11-04-1015`, for example.
3. Copy the new branch's **connection string** (Connect → turn pooling off).
4. **Check it** before trusting it. From your laptop, run the drill script against the branch (it never changes the source):
   ```bash
   SOURCE_URL='<branch connection string>' \
   TARGET_SERVER='postgresql://alison:alison_dev_password@127.0.0.1:5433' \
   backend/scripts/restore-drill.sh
   ```
   Then look at the data itself: open the branch in Neon's SQL editor and query what was lost, e.g. `select * from matters where id = 123;`.
5. Choose how to bring it back:
   - **A few rows lost** (most common): copy just those rows from the branch back into `main`. Do it with care, in a transaction, and write down what you did in the firm's notes.
   - **Everything is wrong**: in Neon, **Restore** `main` to that point in time (Neon keeps a backup of the state you're replacing), or point Render's `DB_URL` at the branch and redeploy.
6. Afterwards: delete the restore branch (it holds a full copy of client data), and write a short note of what happened.

**How far back can we go?** That depends on the Neon plan's *history retention*: hours on Free, days on paid plans. **Check it now:** Neon → Project settings → Storage/History. Before real client data goes in, use a plan with **at least 7 days**, so a mistake found after a weekend can still be undone.

## B. The provider is gone: restore from a logical backup

Neon's history lives at Neon. To survive Neon itself failing (or closing the account), keep a copy somewhere else:
- The owner downloads **Settings → Export data** weekly and keeps the ZIP in the firm's encrypted storage. The CSVs can be imported anywhere.
- Better, before the pilot: a nightly `pg_dump` to a private, encrypted bucket at a *second* provider. This is "TODO before launch" below.

To restore a `pg_dump` file into a new Postgres server:
```bash
createdb -h <host> -U <user> alison_burgess
pg_restore --no-owner --no-privileges --exit-on-error -h <host> -U <user> -d alison_burgess backup.dump
```
Then set `DB_URL` on Render to the new database and redeploy. Use the **same APP_KEY** as before.

## Documents (R2)

R2 stores each file once. Deleting a document in the app only *archives* it (the file stays), so everyday mistakes are covered. A deleted bucket or a broken account is not. Options before launch:
- the weekly **Export data** ZIP (it includes every document version), kept by the owner; and/or
- a scheduled copy of the bucket to a second provider, e.g. with `rclone sync`.

Every file's SHA-256 fingerprint is in the database (and in the export), so a restored file can be proven identical.

## The drill (do it twice a year, and before launch)
1. Run `backend/scripts/restore-drill.sh` against **staging** (SOURCE_URL = staging's Neon connection string). Then do the same against a Neon **point-in-time branch** (part A, steps 2–4).
2. Write the result in the log below: date, source, tables, rows, pass/fail, time taken.

### Drill log
| Date | Source | Result |
|---|---|---|
| 2026-11-04 | Local copy with the 2,000-matter load-test firm (42 tables, 60,937 rows) | ✅ Passed: identical row counts and fingerprints on all tables; 2 s |
| _before launch_ | Staging Neon, and a Neon point-in-time branch | ⬜ To do (needs the Neon account) |

## TODO before real client data
- [ ] Neon plan with ≥ 7 days of history; check the retention setting.
- [ ] Run the drill against staging and a point-in-time branch; log it above.
- [ ] Nightly off-site `pg_dump` (encrypted) to a second provider.
- [ ] A plan for R2 documents (weekly export ZIP and/or a bucket copy).
- [ ] APP_KEY and all keys saved in the password manager, not only in Render.
