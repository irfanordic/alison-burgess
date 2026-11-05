# Lesson 22 — Global search (M7, part 3)

## Why it matters in a law office

The phone rings. "Hi, it's Maria Rivera, about my mother's case." Before Maria finishes her sentence, the lawyer wants the matter open. The caller might give a name, a docket number from a court letter ("NO26P1234GD"), or "the will you sent". That's PRD F9: **one search box that finds contacts, matters (title, reference, docket number), documents and tasks.**

Two rules from earlier lessons still hold:
- **Only your own firm's records.** Every model in the search uses `BelongsToFirm` (lesson 01), so the firm filter is added to each query automatically. A test checks that another firm's "Rivera" never shows up.
- **Closed matters are included.** "The Rivera estate plan from 2019" is a normal search. Open matters come first, and closed ones are labelled.

---

## What we built
- A **search box in the top bar** on every page. Press **`/`** anywhere to jump into it (unless you're already typing in a field). On phones it's a 🔍 icon that opens the search page.
- A **/search page** with up to 5 results per group: Matters, Contacts, Documents, Tasks. "See all" opens the full matters or contacts list with the same search. Documents and tasks link to their matter.
- `GET /api/search?q=…` makes one request with four small queries. It needs at least 2 letters and is limited to 60 searches a minute per person.
- Archived contacts and documents are left out. Finished tasks are shown after open ones, crossed out.
- **Trigram indexes** keep it fast as the firm grows (see below).

## Try it
Log in as `lawyer@demo.test`. Press `/`, type `rivera`, then Enter. You'll see both Rivera matters (one closed) and three contacts. Try `p1234` to find a matter by part of its docket number.

## Concepts

### `ilike '%term%'` and why it gets slow
`ilike` is Postgres's case-insensitive `like`. `%` means "anything here", so `'%rivera%'` finds "Elena **Rivera**" and "**RIVERA** will". The catch is that an ordinary index works like a phone book: it helps only when you know how a name *starts*. For text in the *middle*, Postgres has to read every row. With 2,000 matters and 20,000 tasks you'd notice.

### Trigram indexes (pg_trgm)
A trigram is 3 letters in a row. `rivera` becomes `riv`, `ive`, `ver`, `era` (plus a few at the edges). A **GIN index** on trigrams remembers which rows contain each one. To find `%rivera%`, Postgres looks up those few trigrams and checks only the rows that contain all of them. We added these indexes in `2026_11_04_100000_add_search_indexes.php`. Contacts already had one from lesson 05.

### Escaping wildcards
If someone searches for `%%`, we don't want "match everything". `addcslashes($term, '%_\\')` puts a backslash in front of `%`, `_` and `\`, so they're searched as plain characters. The search on the list pages already did this, and a test now checks it for global search too.

### A GET form is a feature
The search box is a plain `<form method="get" action="/search">`. That gives us several things for free:
- the results have a **URL**, which you can bookmark, share with a colleague or reach with the back button;
- it works before JavaScript loads;
- Next's `<Form>` turns it into a fast in-app navigation once JavaScript is there.

## 🔦 Syntax spotlight: `orderByRaw`
**What it is:** sort by an SQL expression that Laravel's helpers don't cover.

```php
// Open matters first: 0 sorts before 1.
->orderByRaw('case when status = ? then 0 else 1 end', [Matter::STATUS_OPEN])

// Open tasks first (false sorts before true), then ones with a due date, soonest first.
->orderByRaw('completed_at is not null')
->orderByRaw('due_on is null')
->orderBy('due_on')
```

**Always use `?` for values.** Write `?` in the SQL and pass the values in the array. Never paste user input into the string: the `?` keeps it as data, not SQL (that's how SQL injection is stopped).

**Relatives:** `whereRaw`, `selectRaw`, `havingRaw` work the same way.

## Your turn
Still waiting from earlier milestones: **"Unfile"** (lesson 18/19). M7's own slice comes later (the onboarding checklist).

## Interview questions
- *Why is `LIKE '%x%'` slow, and how do you fix it in Postgres?* A b-tree index can't help with a leading wildcard, so it scans every row. A trigram GIN index (pg_trgm) or full-text search can.
- *Full-text search vs. trigram search?* Full-text understands words (stemming: "filing" finds "filed") and ranks results. Trigrams handle parts of words, typos-ish matches and codes like docket numbers. We need the codes, so trigrams.
- *How do you make sure a multi-tenant search never leaks data?* Apply the tenant filter in one central place (a global scope), and test it with a second tenant's look-alike data.
- *Why limit each group to a few results?* It's for navigating, not browsing. It keeps the response small and fast, and "see all" hands over to the paginated list.
