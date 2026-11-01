# Lesson 06 — Conflict checks (M1, part 2)

## The legal rule, simply
A lawyer can't act **against a current client** (Mass. Rule 1.7) or in a matter **substantially related to a former client's** case (Rule 1.9), and one lawyer's conflict counts for the **whole firm** (Rule 1.10). So before opening a matter, the firm searches every name involved against everyone it has ever dealt with — **archived contacts included**, because former clients count.

The lawyer records one decision:
- **Clear** — no conflict.
- **Conflict** — decline the matter (must be explained).
- **Waived** — a conflict exists, but the clients gave informed written consent (must say who, when, where it's filed).

## Design decisions
| Decision | Why |
|---|---|
| **Snapshot the results** in the `results` column | It's evidence of what the firm knew *then*. Renaming a contact later must not change history. (Test: `test_results_are_a_snapshot_…`.) |
| **A decision is made once** (second attempt → 409) | Rewriting a recorded decision would destroy the evidence. To reconsider, run a new check. |
| **`lockForUpdate()`** when deciding | Two lawyers clicking at the same moment can't both decide. |
| **Paralegals run, lawyers decide** (`decide-conflicts` ability) | Mirrors real practice: staff prepare, the lawyer exercises judgement. |
| **Search includes archived contacts** | Former clients are exactly who Rule 1.9 protects. |
| **Never crosses firms** | Showing another firm's clients would itself be a confidentiality breach. (Test: `test_another_firms_contacts_never_appear`.) |

## How the fuzzy search works
Postgres **trigrams** split text into 3-letter chunks (`"rivera"` → `riv`, `ive`, `ver`, `era`…) and compare how many chunks two strings share. `word_similarity(query, name)` asks: *how well does the query match some part of the name?*

We **measured** before choosing a threshold:

| Query | Best match | Score |
|---|---|---|
| Rivera | Daniel Rivera | 1.00 |
| Helena Riviera | Elena Rivera | 0.53 |
| Rivira (typo) | Daniel Rivera | 0.43 |
| Smith | — | 0.00 |

→ Threshold **0.4**, labels: **exact** (identical name/alias, or same email), **strong** (≥ 0.7), **possible** (≥ 0.4).

**Precision vs. recall** — a search can miss real matches (false negatives) or show extra ones (false positives). For conflicts, a miss can cost a lawyer their license; an extra row costs seconds. So we tune for **recall**.

## 🔦 Syntax spotlight: raw SQL with `?` bindings (`selectRaw`)

**What it is.** When Eloquent's normal methods aren't enough (here: Postgres's `word_similarity()` function), you write a piece of SQL yourself. The values still go in safely, as **bindings**.

```php
// app/Actions/SearchForConflicts.php
Contact::query()
    ->selectRaw('word_similarity(?, display_name) as name_score', [$name])
    ->selectRaw('lower(email) = ? as email_match', [$email]);
```

**How it works.** Each `?` is a placeholder. The array after it holds the values, in order. The SQL text and the values travel to the database **separately**, so a value can never be read as SQL.

**Without bindings (never do this):**
```php
->selectRaw("word_similarity('$name', display_name)")   // ❌
```
A client named *O'Brien* would break the query (the `'` ends the string early), and someone typing `x') or 1=1 --` could change what the query does. That's **SQL injection**, one of the oldest and most damaging web bugs.

**Rules of thumb:**
- Normal builder methods (`where('email', $email)`) bind for you. Only the `…Raw` methods need you to use `?` yourself.
- Bindings work for **values** only, never for column or table names. If a column name comes from the user, check it against an allow-list.

**Close relatives:** `whereRaw('… ?', [$v])`, `orderByRaw(...)`, `DB::select('select … where id = ?', [$id])`, and named placeholders like `:name` with `['name' => $v]`.

## Bugs from this session
1. **`? IS NOT NULL` with a null parameter** → Postgres: "could not determine data type of parameter". A bare `NULL` has no type. Fix: decide in PHP which SQL to send.
2. **Hydration mismatch from a module-level counter.** `let nextKey = 1` at the top of a file lives as long as the server process, so it kept counting across *all* requests while each browser started at 1. Server HTML said `name-2`, the browser expected `name-1`. Fix: `useId()` + `useRef()` inside the component. **Rule: no mutable module-level state in server-rendered code** — it's shared between requests (and users).

## Interview questions
- *What's a trigram index and when would you use one?* — Index of 3-character chunks; makes `ILIKE '%x%'` and fuzzy matching fast in Postgres.
- *Precision vs. recall — give an example where you'd favour each.* — Conflict checks/medical screening favour recall; spam filters favour precision.
- *Why store a snapshot instead of recomputing?* — When the result is a historical record (invoices, audit trails, conflict checks), recomputing with today's data would rewrite history.
- *What causes a React hydration mismatch?* — Server and client render different HTML: random values, dates/locales, `typeof window` branches, or shared module state on the server.
