# Lesson 08 — Pipelines (M2)

## Your explanation of the lock — checked ✅
You said: two people creating matters at the same moment collide (a race condition); the lock makes the second one wait until the first has finished; and a unique database rule stops duplicates as a last resort. That's exactly right. Interview phrasing: *"serialize the writes with a lock, and back it with a unique constraint."*

## IDOR, explained (you asked)
**IDOR = Insecure Direct Object Reference** — the app trusts an ID the user sends without checking it belongs to them.

Hotel analogy: room keys are numbered cards and the door only checks the card *exists*, not that it's *your* room. Change "204" to "205" and you're in your neighbour's room.

In our app, a user at another firm sends `{ "client_contact_id": 8 }` while guessing numbers. If we only checked "contact 8 exists", they could attach **your** client to **their** matter and read their details. The fix is always **"exists in your firm"**:
```php
Rule::exists('contacts', 'id')->where('firm_id', $firmId)
```
We guard three doors: reading (tenant scope → 404), IDs inside forms (validated within the firm), and nested URLs (scoped bindings). This PR adds a fourth: moving a matter only accepts a stage from **its own firm and practice area**.

---

## What we built
- **Stages per practice area**, created automatically for every firm (Probate defaults are the design partner's folders: Intake → Appointment → Accounting → Litigation).
- **The board** (`/pipeline`): columns = stages, cards = open matters. Drag a card, or use its "Move to" menu.
- **Stage history** on each matter: who moved it, from where, to where, when.
- **Owners manage stages** (`/settings/pipelines`): rename, reorder, add, delete (only when empty; never the last one).

## Concepts

### Optimistic UI
The card moves **immediately**; the request goes to the server in the background; if it fails, the card snaps back and an error shows. The app feels instant, and stays correct. Trade-off: you must handle the failure path (we test it by keeping a copy of the previous state).

### Accessibility: never drag-only
Dragging needs a mouse and good motor control. Every card also has a **"Move to" menu** (keyboard and screen-reader friendly), and an invisible **live region** (`aria-live="polite"`) announces "Moved Estate of Ruth Chen to Accounting." Settings use **up/down buttons** instead of drag for reordering.

### History as a snapshot (again)
`stage_changes` copies the stage **names** at the moment of the move. Rename "Appointment" to "PR appointed" later, and old history still says "Appointment" — which is what really happened. (Verified in the browser.)

### Migrations are frozen in time
The stages migration has its **own copy** of the default list instead of importing `DefaultStages` from the app. If someone edits the defaults later, an old migration must still do exactly what it did when it was written.

### Expand / contract (zero-downtime schema changes)
We replaced the empty `matters.stage` text column with `stage_id` in one step — safe only because it was always empty. With real data you'd: (1) **expand** — add the new column and fill it; (2) deploy code that uses it; (3) **contract** — drop the old column in a later release.

### Fail-closed scopes outside a request
A bug we caught: the move action loaded the current stage through the tenant scope. With **no logged-in user** (seeders, and soon queued jobs for deadline reminders) the fail-closed scope returned nothing, and history lost the "from" stage. Fix: look it up by its exact ID, which is safe because the ID came from the matter, not from user input. Lesson: **background code has no "current user"** — design for it.

### Purity in React
The linter rejected `Date.now()` during rendering: a component should give the same output each time it runs. "Days in stage" moved to the **API**, which computes **calendar days in Boston** (tested at 11 PM).

### Testing what automation can't click
Browser automation can't trigger native drag-and-drop. We tested the real handlers by dispatching `dragstart` → `dragover` → `drop` events, and confirmed the result in the database.

## 🔦 Syntax spotlight: `router.refresh()` (and its siblings)

**What it is.** A way, from a client component, to ask Next.js to re-run the **server** components for the current page and fetch fresh data, without a full page reload.

```tsx
// src/app/(app)/pipeline/board.tsx
const router = useRouter();               // from "next/navigation"

// Optimistic update: move the card now; undo it if the server says no.
setMatters((current) => current.map((m) => (m.id === matterId ? { ...m, stage_id: stageId } : m)));
const result = await send("POST", `/api/matters/${matterId}/stage`, { stage_id: stageId });
if (!result.ok) {
  setMatters(previous);                   // roll back
  return;
}
router.refresh();                         // re-sync with the server in the background
```

**How it works.** `refresh()` re-renders the server parts of the page with new data and merges them in. Client state (scroll position, `useState`, what's typed in a box) survives. A browser reload throws all of that away.

**The router's other methods:**
| Call | Does |
|---|---|
| `router.push("/matters/5")` | go to a page (adds a history entry, so Back works) |
| `router.replace(url)` | go there without a new history entry |
| `router.back()` | like the browser's Back button |
| `router.refresh()` | same page, fresh server data |

**Gotchas:**
- Import from `next/navigation`. The old `next/router` belongs to the Pages router and doesn't work here.
- A component that copied server data into `useState` won't see the refreshed data on its own. That's why our panels use `key={JSON.stringify(data)}`: a new key remounts the component with the new data.

**Where else:** the timer widget calls `router.refresh()` after you stop it (lesson 15), so the matter's time list picks up the new entry.

## Interview questions
- *What is optimistic UI and what's the risk?* — Update the screen before the server confirms; you must roll back cleanly on failure.
- *How do you make drag-and-drop accessible?* — Provide a keyboard alternative and announce changes with an ARIA live region.
- *Why shouldn't a migration import application code?* — Migrations must be reproducible forever; app code changes.
- *What's the expand/contract pattern?* — A way to change a database schema across several deploys without downtime.
- *What breaks when code runs in a queue worker instead of a web request?* — There's no session or logged-in user; anything that depends on "current user" (like a tenant scope) needs explicit context.
