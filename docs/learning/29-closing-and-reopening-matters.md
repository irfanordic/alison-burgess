# Lesson 29 — Closing a matter safely, and reopening it (UX review fix)

## Why this matters to a law firm

*(Simplified for understanding. It's not legal advice.)*

**Closing** a matter tells the firm "this work is finished": the plan is signed, the petition was dismissed, the estate is settled. In our app, closing also does things you can't see:
- Its deadlines and tasks **leave everyone's dashboard**.
- **Reminders stop.**
- Its deadlines, tasks and hearings become **read-only**.

That's exactly right for finished work and dangerous for unfinished work. A missed court deadline is one of the most common reasons lawyers face malpractice claims. If someone closes a matter with a hearing still on the calendar, nobody is reminded about it.

Cases also **come back**:
- the other side appeals;
- a family files a motion after the decree;
- a guardian's annual report is due;
- a client returns to update the will that was "done".

Before this change, closing was a one-way door. There was no Reopen button anywhere, not even in the API.

## What we built
- **A pre-close checklist.** Clicking *Close matter* first asks the API what's still open, then lists it:
  - deadlines still ahead (or still missing a date);
  - hearings and meetings still scheduled;
  - open tasks;
  - timers running on the matter;
  - billable time and expenses not on an invoice;
  - draft invoices.

  The money lines only show for people allowed to see billing.
- **Warn, don't block.** You can still close it. Sometimes leaving things open is correct, e.g. a dismissed case whose hearing will simply never happen.
- **Reopen matter** on the Closed card. It clears the closing reason and date. The old ones stay in the **audit log** (`matter.reopened`, with the reason "before").
- API: `GET /api/matters/{id}/close-check` and `POST /api/matters/{id}/reopen`, both scoped to your firm (another firm's matter is a 404).

## Concepts

### Warn vs. block
A **blocking** rule refuses the action ("you can't close this until every task is done"). A **warning** explains the consequences and lets the person decide. Block when the action is never right (closing a matter before it opened). Warn when it's usually wrong but sometimes right. Too many blocks and people find workarounds; too few warnings and they make mistakes without knowing.

**Why this matters:** "Undo" and "warn before" are the two safety nets for actions people can't easily reverse. Teams add them because every irreversible click without them eventually becomes a support ticket, or a manual database fix in production.

### Reversible beats "Are you sure?"
"Are you sure?" pop-ups get clicked through on autopilot. Making an action **reversible** (Reopen) is the stronger protection. The checklist tells you *what* you'd be leaving behind; Reopen means a mistake costs one click.

### Keep history when you undo
Reopening sets `closing_reason` and `closed_on` back to empty, but the audit log keeps the old values. That's a common pattern: the current row shows *now*, and the log keeps *what happened*.

## 🔦 Syntax spotlight: `Gate::allows()` vs. `Gate::authorize()`
```php
$seesBilling = Gate::allows('view-billing');   // true / false: decide what to include
Gate::authorize('view-billing');               // throws 403 if not allowed: stop the request
```
`authorize` is a bouncer: no permission, no entry. `allows` is a question: "can this person see money?" The close-check is useful to everyone (paralegals close matters too), so it uses `allows` and sends `null` for the money fields instead of refusing the whole request.

## Your turn
No new slice in this step. You still have **"Unfile"** (lesson 18/19) and the **onboarding checklist** (lesson 27).

## Interview questions
- *When would you warn instead of blocking?* When the action is usually a mistake but sometimes legitimate. Blocking those pushes people into workarounds.
- *Why is undo better than a confirmation dialog?* People click through confirmations by habit. Undo protects them even when they weren't paying attention.
- *How do you reverse a state change without losing history?* Record the old values (an audit log or events table) before changing the row.
- *How do you return partial data to users with different permissions?* Check the permission with a boolean (`Gate::allows`) and leave out or null the restricted fields, instead of failing the whole request.
