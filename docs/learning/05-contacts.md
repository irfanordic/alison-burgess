# Lesson 05 — Contacts (M1, part 1)

## The domain in one paragraph
A **contact** is anyone or any organization the firm deals with: a client, the client's son, a doctor, a hospital, a court, the other side's lawyer. A contact's **role belongs to a matter, not to the contact** — Mrs. Rivera is the *client* in her estate plan and the *respondent* in her guardianship case. So roles will live in `matter_participants` (next PR). Contacts also carry **aliases** (maiden or former names) so the **conflict check** finds people under every name they've used. Legal records are **archived, never deleted**.

## Data-model decisions (and why)
| Decision | Why |
|---|---|
| `type` = person \| organization, one table | Courts and hospitals play roles in matters just like people do. One table keeps "who's involved?" simple. |
| `display_name` **derived** on every save (model `saving` hook) | One column to show, sort and search — and it can't drift out of sync with first/last name. |
| `aliases` as **jsonb** array | A short list that's always read with the contact. A separate table would be overkill for v1. |
| `date_of_birth` as **date** (no time) | A birthday has no time zone. A timestamp could shift it by a day. |
| `archived_at` instead of deleting | Ethics rules require keeping files; archived contacts still show on old matters. |
| **pg_trgm** extension + GIN index on `display_name` | Makes `ILIKE '%rivera%'` fast on big tables, and enables fuzzy matching ("Rivira" ≈ "Rivera") for conflict checks. |

## Laravel concepts you met
- **`Route::apiResource('contacts', …)`** creates the 5 REST routes in one line:

  | Verb | URL | Method | Meaning |
  |---|---|---|---|
  | GET | /api/contacts | index | list |
  | POST | /api/contacts | store | create |
  | GET | /api/contacts/{contact} | show | read one |
  | PUT/PATCH | /api/contacts/{contact} | update | change |
  | DELETE | /api/contacts/{contact} | destroy | remove (we archive) |

- **Route model binding + global scope = free tenant safety.** `show(Contact $contact)` makes Laravel load the row from `{contact}` — *through* the `BelongsToFirm` scope. Another firm's contact is simply not found → **404** (not 403, which would confirm it exists).
- **Form Request with a cleanup method** (`ContactRequest::contactData()`): validate first, then normalise (uppercase state, drop blank aliases, clear fields that don't apply to the type).
- **`ConvertEmptyStringsToNull` middleware** turns `"   "` into `null` *before* validation. That broke `aliases.*` → `string` until we allowed `nullable`.
- **`getDirty()` vs `getChanges()`**: *dirty* = changed in memory, not saved yet; *changes* = what the last save actually wrote. `display_name` is computed during save, so the audit diff must use `getChanges()` after saving.
- **Escaping LIKE wildcards**: in SQL `LIKE`, `%` and `_` are wildcards. A user searching for `%` would match everything. `addcslashes($term, '%_\\')` makes them literal. (The value itself is still a bound parameter, so this isn't SQL injection — it's *pattern* injection.)

## Frontend concepts
- **Search state in the URL** (`/contacts?q=morales&page=2`): bookmarkable, shareable, and the back button works. `searchParams` arrives as a Promise in Next 16 — await it inside `<Suspense>`.
- **`<Form>` from `next/form`**: a normal GET form (works without JavaScript) that becomes client-side navigation when JS is loaded. That's **progressive enhancement**.
- **One form, two modes**: `ContactForm` creates when `contact` is missing and edits when it's given. `key={contact.updated_at}` remounts it after a save so it shows fresh values.

## 🔦 Syntax spotlight: `$request->validate([...])`

**What it is.** Laravel's built-in way to check everything that arrives in a request before you use it.

```php
// app/Http/Controllers/TaskController.php (ContactRequest does the same in a class)
$data = $request->validate([
    'title' => ['required', 'string', 'max:200'],
    'due_on' => ['nullable', 'date_format:Y-m-d'],
    'assigned_to' => ['nullable', 'integer', Rule::exists('memberships', 'user_id')->where('firm_id', $firmId)],
], [
    'title.required' => 'Give the task a title.',   // optional: your own wording
]);
```

**How it works.**
- On success it returns **only the fields you listed** (`$data`). Anything extra the browser sent, like `firm_id`, is dropped. That's a second guard alongside `#[Fillable]`.
- On failure it stops and answers **422** with `{"message": …, "errors": {"title": ["…"]}}`. That `errors` object is exactly what the frontend's `result.errors` shows under each field.

**The three words people mix up:**
| Rule | Field missing | Field sent as `null` |
|---|---|---|
| `required` | ❌ error | ❌ error |
| `sometimes` | ✅ skipped (great for "edit only what you send") | the other rules run |
| `nullable` | ✅ | ✅ allowed |

**Two ways to write rules:** `'required|string|max:200'` (one string) or `['required', 'string', 'max:200']` (an array). We use arrays everywhere, because rule *objects* like `Rule::exists(...)` only fit in an array.

**Close relatives:** Form Request classes (`ContactRequest`, `MatterRequest`) hold the same rules plus `authorize()` and `after()` hooks. `$request->validated()` returns the clean data inside one.

## Bugs from this session (all fixed)
1. **Stale dev server after switching branches.** Turbopack's cache claimed `backendGet` "is not a function" though the file had it. Fix: stop the server, delete `.next/dev`, start again. Rule: *restart dev servers after switching branches with big changes.*
2. **`pgrep -f "next dev"` matched itself** — the shell command running pgrep contains the text "next dev". Checking the port (`ss -ltnp | grep :3000`) is more reliable.
3. **Logging in while already logged in hung the button.** Laravel's `guest` middleware answered with a redirect to its own origin; the browser blocked it (CORS); `fetch` threw; nothing caught it. Fixes in three layers: the API answers JSON callers with **409**, `/login` skips the form for logged-in users, and `send()` uses `redirect: "error"` + try/catch so a network problem shows a message instead of hanging.

## Interview questions
- *What's the difference between 401, 403 and 404 for a record in another tenant?* — 401: not logged in. 403: logged in, not allowed (reveals the record exists). 404: we pretend it doesn't exist — preferred across tenants.
- *Soft delete vs hard delete?* — Soft delete marks a row as removed (`archived_at`/`deleted_at`) so history, audits and references survive. Hard delete removes it. Regulated industries usually soft delete.
- *How would you make `WHERE name ILIKE '%x%'` fast?* — A normal B-tree index can't help with a leading `%`. Use a trigram (pg_trgm) GIN index.
- *Why derive a column instead of computing it in every query?* — Simpler queries, indexable, consistent. Trade-off: it must be kept in sync, which we do in exactly one place (the model's `saving` hook).
