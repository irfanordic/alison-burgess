# Lesson 30 — Deadlines entered by hand (UX review fix)

## Why this matters to a law firm

*(Simplified for understanding. It's not legal advice.)*

Most deadlines in this app are **calculated**: a rule says "the commitment hearing must begin within 5 business days of the petition", you enter the petition date, and the app counts the days (skipping weekends and court holidays, lesson 09).

But many dates come from **nobody's rule**:
- A judge's order: "The inventory shall be filed by December 3."
- A scheduling conference: "Status report due in 30 days." (The judge picked 30; no statute did.)
- An agreement with opposing counsel: "We'll exchange documents by the 15th."

Lawyers call putting every one of these on the calendar **docketing**. A firm's docket is only trustworthy if *everything* is on it. Before this change, the app had nowhere to put a court-ordered date. That pushed people back to paper or a separate calendar, the gap where deadlines get missed.

## What we built
- **Add a deadline** on the matter's Deadlines card: what's due, the date, whose deadline (ours or the other party's), and an optional source ("Court order of Nov 3").
- **Who confirms:** an owner or lawyer's entry is **confirmed** at once, because they typed the date themselves. A paralegal's entry is **unconfirmed** until a lawyer confirms it, just like a calculated deadline (the same "paralegal prepares, lawyer confirms" rule as lesson 09).
- An **Entered by hand** badge. There's no "Rule not yet verified" badge, because there's no rule.
- **Remove**, for hand-entered deadlines added by mistake. Calculated deadlines can't be removed (change the key date instead), and a confirmed one needs a lawyer to remove it.
- Hand-entered deadlines show up wherever deadlines do: the matter, the dashboard and reminders.
- Audit log entries: `deadline.created` and `deadline.deleted`.

## Concepts

### Reusing a table instead of making a new one
The `deadlines` table already allowed it. `deadline_rule_id` is nullable, and the migration's comment even says *"hand-made deadlines aren't limited"*. A hand-entered deadline is a row with no rule and no trigger, so `Deadline::isManual()` is just:

```php
return $this->deadline_rule_id === null && $this->trigger === null;
```

**Why this matters:** one table means the dashboard, reminders and the confirm button all work for the new kind of deadline **without changing a line**. A separate `manual_deadlines` table would have meant teaching all three about it, and forgetting one would be exactly the missed-deadline bug we're trying to prevent.

### Fitting the existing rules
Confirming a deadline needs a `computed_on` date (the rule's answer). For a hand-entered deadline, the person's date *is* the answer, so we save `computed_on = due_on`. Now **Confirm** works for a paralegal's entry with no special case.

## 🔦 Syntax spotlight: the array spread `[...$data, 'key' => value]`
```php
$deadline = new Deadline([...$data, 'computed_on' => $data['due_on']]);
```
`...$data` unpacks the validated fields (title, due_on, owner, source_citation) into a new array, and `'computed_on' => …` adds one more. It's the PHP version of JavaScript's `{ ...data, computed_on: data.due_on }`. Since PHP 8.1 it works with string keys too.

## Your turn
No new slice in this step. You still have **"Unfile"** (lesson 18/19) and the **onboarding checklist** (lesson 27).

## Interview questions
- *When should a new kind of record get its own table?* When it behaves differently: different fields, rules or lifecycle. If it's the same thing from a different source, a nullable column or a flag keeps every feature working for both.
- *Why audit deletions, not just creations?* A missing deadline is the dangerous case. The log shows who removed it, when, and what it said.
- *How do you stop people deleting computed data?* Make the API refuse it (409 with an explanation) and don't show the button. The UI is a convenience; the API is the rule.
