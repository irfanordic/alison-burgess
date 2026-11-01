# Lesson 17 — Payments and "who owes what" (M5, part 3)

## The law behind it, in plain English

*(Simplified for understanding. It's not legal advice.)*

**Getting paid is the last step of billing.** A client pays by check, card or bank transfer, sometimes in parts. The firm records each payment against the invoice it pays, so it always knows which invoices are settled and which aren't.

**Earned money vs the client's money.** This is the most important money rule for lawyers. Money a client pays for work that's **already done and invoiced** is the lawyer's: it's **earned**, and it goes into the firm's normal (**operating**) bank account. Money paid **in advance**, for work not done yet (a **retainer**), still belongs to the client. It must sit in a separate **client trust account** (in Massachusetts usually an **IOLTA** account) until it's earned. Mixing the two is called **commingling**. It's one of the most common reasons lawyers get disciplined (Mass. Rule 1.15). This part only records payments of **issued invoices**, which is earned money. Trust accounting is its own feature (P1-5) and needs a lawyer or accountant to review it before launch.

**Why the app refuses overpayments.** If a client pays $1,100 on a $1,000 invoice, the extra $100 isn't earned. It's the client's money, and handling it properly means a refund or the trust account. Rather than quietly keeping it as "credit", the app refuses any payment above what's still owed. The lawyer deals with the extra money deliberately.

**Accounts receivable (A/R).** All the money clients owe the firm for invoices already sent is called **accounts receivable**. Small firms often struggle here: the work is done, but the money doesn't arrive, and nobody notices for months. The standard tool is an **aging report**, which sorts unpaid invoices by how late they are:

| Bucket | Meaning |
|---|---|
| Not yet due | sent, due date still ahead |
| 1–30 days overdue | a friendly reminder usually works |
| 31–60 | time for a phone call |
| 61–90 | serious, and getting harder to collect |
| Over 90 | often never paid. Firms track this closely. |

The older a debt gets, the less likely it is to be paid. So the report lists the **most overdue first**: it's a to-do list for follow-up calls.

**A void invoice with payments.** If money has been received against an invoice, you can't just cancel the invoice: the money has to be accounted for. So the app won't void an invoice that has payments. If a payment was recorded by mistake, you delete that payment first (the record stays, marked deleted), then void.

---

## What we built
- **Record payment** on an issued invoice (Payments card on the invoice page): amount (pre-filled with what's owed), date, method, optional reference such as a check number.
- **Status follows the money**: Sent → **Partially paid** → **Paid**. Deleting a mistaken payment moves it back.
- An invoice with payments **can't be voided**.
- **Billing → Who owes what**: the total owed, the five aging buckets, and every unpaid invoice grouped by matter and client, most overdue first.
- Invoice pages and PDFs show **payments, "Paid", and "Balance due"** (or "Paid in full"). Billing list filters for Partially paid and Paid.
- **Fixed the browser preview** (`.claude/launch.json`): the frontend now starts Next.js directly, so the pnpm version mix-up from lessons 15–16 is gone.

## Concepts

### A status nobody sets by hand
There's no "mark as paid" button. `Invoice::refreshPaymentStatus()` adds up the payments and **derives** the status:

```php
$this->status = match (true) {
    $this->paid_cents === 0 => InvoiceStatus::Sent,
    $this->paid_cents < $this->total_cents => InvoiceStatus::PartiallyPaid,
    default => InvoiceStatus::Paid,
};
```

If people could set the status separately from the payments, the two would eventually disagree: an invoice marked "Paid" with $0 received. Deriving one from the other makes that impossible. It's the same idea as "totals are computed, never accepted" in lesson 16.

### A stored total, guarded twice
`invoices.paid_cents` is a stored copy of the payments' sum, so lists and the aging report don't re-add payments for every invoice. Stored copies can drift, so two guards keep it honest:
1. It's only ever written by `refreshPaymentStatus()`, which recomputes it from the payments.
2. A database **CHECK** rule, `paid_cents <= total_cents`, makes overpaying impossible even if PHP has a bug.

### Two payments at the same moment
Two browser tabs each see "$500 owed" and each record $500. Without care, the invoice ends up paid twice. `RecordPayment` **locks the invoice row** first, so the second request waits, then sees "$0 owed" and is refused. It's the same tool we used for invoice numbers and the timer. Once you recognise "check something, then change it based on what you saw", you'll see it everywhere. The bug class is called **check-then-act**.

### Testing the edges
Bucket boundaries are where off-by-one bugs live: is a 30-day-late invoice in "1–30" or "31–60"? `AgingTest` checks every edge (0, 1, 30, 31, 60, 61, 90, 91) with `#[TestWith]`, one line per case. Testing exactly at and just past each boundary is called **boundary value testing**.

## 🔦 Syntax spotlight: Collections (`groupBy`, `map`, `sum`, `sortBy`)

**What it is.** A Laravel **Collection** is an array with superpowers: a chain of methods for filtering, grouping, transforming and adding up. Every Eloquent `->get()` returns one, and `collect($array)` makes one from any array.

```php
// app/Http/Controllers/ReceivablesController.php (simplified)
$rows = $invoices                                              // a Collection of invoice arrays
    ->groupBy(fn (array $invoice) => $invoice['matter']->id)   // [matterId => Collection of its invoices]
    ->map(fn (Collection $group) => [                          // turn each group into one row
        'balance_cents' => $group->sum('balance_cents'),       // add up a key
        'oldest_days_overdue' => $group->max('days_overdue'),
        'invoices' => $group->sortBy('due_on')->values(),
    ])
    ->sortBy([['oldest_days_overdue', 'desc'], ['balance_cents', 'desc']])   // sort by two keys
    ->values();                                                // renumber keys 0, 1, 2…

$invoices->where('bucket', '61_90')->sum('balance_cents');     // filter, then add up
```

**How to read a chain:** each method returns a *new* collection, so you read top to bottom like a recipe: group these, turn each group into a row, sort, done.

**Methods you'll use constantly:**
| Method | Does |
|---|---|
| `map(fn)` | change every item |
| `filter(fn)` / `where('key', $value)` | keep only some items |
| `sum('key')`, `max`, `min`, `avg`, `count()` | aggregate |
| `groupBy('key' or fn)` | bucket items by something |
| `pluck('key')` | just that field from every item |
| `sortBy('key')` / `sortByDesc` | order (keeps the old keys, hence `values()`) |
| `first(fn)`, `contains(fn)` | find |
| `keyBy('id')` | index by a field |

**Gotcha: `values()`.** `sortBy`, `filter` and `groupBy` keep the original keys. Turned into JSON, an array with gaps in its keys (`{0:…, 3:…}`) becomes an *object*, not a list, and the frontend's `.map()` breaks. End with `->values()` before returning a list.

**When to use the database instead:** collections work in PHP memory. For thousands of rows, ask the database to do it (`->sum('amount_cents')` on a *query*, or `groupBy` + `selectRaw('sum(...)')`). One firm's unpaid invoices are a few dozen rows, so a collection is clearer here.

**Same idea in JavaScript:** `array.map`, `.filter`, `.reduce` (our `sumEntries()` in lesson 15).

## Things I hit (worth remembering)

**Postgres reorders JSON keys.** A test compared the audit log's metadata with `assertSame(['status_before' => …, 'status_after' => …], …)` and failed. The values were right, but the order differed. A `jsonb` column stores keys in its own order, so `assertEquals` (which ignores key order) is the right check. `assertSame` also checks the order.

**Testing without clicking.** My browser pane wasn't painting again, so React couldn't make the payment form clickable. Instead of skipping the check, I sent **the exact request the form sends**, from inside the logged-in page, with the same security header (the CSRF token, lesson 01): a one-cent overpayment was refused, the exact balance marked the invoice Paid, and "Who owes what" went to $0. It's not as complete as clicking (it doesn't test the form's own code), so the PR says what was and wasn't checked that way.

**Re-seeding logs everyone out.** `migrate:fresh --seed` recreates the users, so old login cookies point to nobody. If the app suddenly sends you to the login page after a reseed, that's why.

## M5 is complete 🎉
Time tracking (part 1), invoices (part 2), payments and receivables (part 3): the PRD's F6 and F7 are in place. Next is **M6, Gmail**: connect a Google account and file emails to matters. It needs a Google Cloud project set up first (PRD §14 dependencies).

## Your turn
Still the **pro bono hours report** from lesson 15, whenever you have time. We'll do it step by step.

## Interview questions
- *How do you keep a status consistent with the data it describes?* — Derive it from the data instead of storing it independently, or update both in one transaction from one code path.
- *You store a running total (`paid_cents`). What can go wrong, and how do you guard it?* — It can drift from the real sum. Recompute it from the source on every change, in the same transaction, and add a DB constraint for impossible values.
- *What's a check-then-act race, and how do you fix it?* — Two requests both check a condition, then both act on it. Lock the row (`SELECT … FOR UPDATE`), use an atomic conditional update, or a unique constraint.
- *What's an aging report?* — Unpaid invoices bucketed by days past due (0–30, 31–60, …). It's the standard accounts-receivable view for deciding whom to chase first.
- *Why not accept an overpayment as credit?* — In some domains (legal trust money, regulated funds) excess money isn't yours to hold casually. Refusing it forces a deliberate decision, such as a refund.
