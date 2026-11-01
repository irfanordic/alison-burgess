# Lesson 16 — Invoices (M5, part 2)

## The law behind it, in plain English

*(Simplified for understanding. It's not legal advice.)*

**What an invoice is.** An invoice is a formal request for payment: *this is what we did, this is what it costs, please pay by this date*. For a law firm it's also a record that may be read years later by an accountant, a tax auditor, the client in a fee dispute, or a court checking whether a fee was reasonable. So an invoice must be **clear** (the client can see what each charge is for), **accurate** (the numbers add up), and **permanent** (once sent, it isn't quietly changed).

**Fees vs costs.** An invoice can contain two different kinds of money:
- **Fees**: what the lawyer charges for their own work, either hourly time or a flat fee.
- **Costs** (also called **expenses** or disbursements): money spent along the way, such as copies or postage. A special kind is the **pass-through cost**: money paid to *someone else* on the client's behalf, like a probate court's filing fee or the newspaper that prints a legal notice. The lawyer earns nothing on it, so it's billed **at exactly what it cost**. Massachusetts' fee rule (Rule 1.5) expects lawyers to explain the basis of fees *and expenses* to the client, and clients understand a bill better when "court fees" are clearly separate from "my lawyer's fee". That's why pass-through costs get **their own section** on our invoices.

**Flat fees in stages.** A flat fee can be billed all at once, or in parts: for example half when the work starts and half when the will is signed. (Open question 5 asks how our design partner does it.) The app lets you bill any part of the flat fee on each invoice, and never more than was agreed in total.

**Who never gets an invoice.**
- **Court-appointed (CPCS) matters**: the state agency pays the lawyer, not the client. That work is reported to CPCS in its own format (a later feature, P1-6), so the app refuses to make a client invoice for it.
- **Pro bono matters**: free work is never invoiced.

**Why numbers matter.** Businesses number invoices in an unbroken sequence: 0001, 0002, 0003. If invoice 0003 is missing, an accountant or auditor will ask why. Was it hidden? Was income left out of the books? So the rule is: once a number is used, the invoice stays on file forever. If it was wrong, it's **voided** (cancelled, still on file, marked VOID with a reason), never deleted. A replacement gets the next number.

**Drafts don't count yet.** Before an invoice goes out, the lawyer reviews it: takes off a line that shouldn't be charged, checks the totals. Only when it's **issued** does it become official. That's why drafts have no number and can be deleted freely.

---

## What we built
- **Expenses** on each matter (Billing card → Add expense), including **pass-through costs**.
- **Flat fee** amount on the matter (Edit matter → Flat fee), billable in stages.
- **Draft invoices**: one click on a matter's Billing card puts all unbilled billable time, expenses and the remaining flat fee on a draft. Review it, remove lines, then **Issue**.
- **Issue**: gives the invoice the firm's next number (`INV-2026-0001`), sets the issue and due dates, and **freezes** it.
- **Void**: cancels a sent invoice with a reason. It stays on file, and its time and expenses become unbilled again.
- **PDF** download (drafts are watermarked DRAFT, voided ones VOID).
- **Billing** page: every invoice in the firm, filterable by status.
- **Settings → Rates & invoices**: the firm's address, email, phone, payment terms (days to pay) and footer.
- Billed time and expenses are **locked**, and the time list shows "Billed · INV-2026-0002".
- New library: **`barryvdh/laravel-dompdf`** (you approved it), which turns HTML into PDF.

## Concepts

### A state machine: draft → sent → void
An invoice is always in exactly one **status**, and only certain moves are allowed:

```
draft ──issue──▶ sent ──void──▶ void
  │
  └──delete──▶ (gone)
```

(Part 3 adds `partially_paid` and `paid`.) Each action checks the current status first: `VoidInvoice` refuses a draft ("a draft isn't voided, it's deleted"), and editing anything on a sent invoice answers 409. Writing the allowed moves down like this is called a **state machine**. It turns "what can happen to an invoice?" into a short list you can test.

### The number is given when issuing, not when drafting
If drafts got numbers, deleting one would leave a gap. So `IssueInvoice` assigns the number at the last moment. The same race-condition trick as matter references (lesson 07) applies: **lock the firm's row**, read the highest number, add one. A second issue at the same instant waits for the lock, and a unique index on `(firm_id, number)` is the final safety net. `test_issuing_numbers_invoices_without_gaps_per_firm_and_freezes_them` deletes a draft first and proves the next real invoice is still `0001`.

### Freezing = copying (snapshots, the big one)
When an invoice is issued, everything on it becomes a **copy**:
- each **line** copies its date, description, hours, rate and amount from the time entry or expense;
- **`bill_to`** copies the client's name and address;
- **`firm_details`** copies the letterhead.

So if Grace Okafor moves house next year, her old invoices still show the address they were sent to, which is what happened in reality. The test changes the address after issuing and checks that the invoice didn't change. (Drafts show the *live* address, because they haven't been sent yet.)

### Locking billed work
Each time entry and expense has an `invoice_id`: "currently billed on this invoice". While it's set, the API refuses to edit or delete the item (409), and the next draft skips it. Removing the line from a draft, deleting the draft, or voiding the invoice clears it again. Strictly, this is a duplicate of information the invoice lines already hold. We store it on purpose, because "what's unbilled?" becomes a one-line query (`whereNull('invoice_id')`), and the lock is impossible to miss.

### Actions: one class per business operation
`CreateInvoiceDraft`, `IssueInvoice` and `VoidInvoice` live in `app/Actions/`. Each does one job, inside one transaction. The controller just validates input and calls the action. That keeps the controller short, and lets the seeder reuse the same code to create its demo invoice. An action can stop with `throw ValidationException::withMessages(['flat_fee_cents' => '…'])`: the transaction rolls back, and Laravel answers 422 exactly like a normal validation error.

### Totals are computed, never accepted
The browser never sends a total. `Invoice::recalculate()` adds up the lines (each already a whole number of cents), section by section. The browser could be buggy, out of date, or tampered with, so money is always calculated on the server (PRD F7).

### Server-side PDFs
dompdf takes HTML and draws it as a PDF. We write the invoice as a **Blade template** (see the spotlight below), render it with the invoice's data, and send it as a download. dompdf only understands older, simpler CSS (tables, no flexbox or grid), so the template lays everything out with tables.

## 🔦 Syntax spotlight: Blade templates (`{{ }}`, `@if`, `@foreach`)

**What it is.** Blade is Laravel's template language: HTML with a few extras for inserting data and looping. Files end in `.blade.php` and live in `resources/views/`. Ours is `resources/views/invoices/pdf.blade.php`.

```blade
<h1>{{ $firm['name'] }}</h1>                       {{-- print a value, safely escaped --}}

@if ($invoice['status'] === 'draft')
    <div class="stamp">DRAFT</div>
@elseif ($invoice['status'] === 'void')
    <div class="stamp">VOID</div>
@endif

@foreach ($rows as $line)
    <tr>
        <td>{{ $line['description'] }}</td>
        <td>{{ Money::format($line['amount_cents']) }}</td>
    </tr>
@endforeach

@continue($rows->isEmpty())                        {{-- skip to the next loop round --}}
@php $rows = $lines->where('section', $section); @endphp   {{-- a little plain PHP --}}
```

And it's rendered from PHP with `view('invoices.pdf', ['invoice' => $data])`, or here `Pdf::loadView('invoices.pdf', [...])`. The dots in `'invoices.pdf'` stand for folders.

**`{{ }}` escapes, and that matters.** `{{ $line['description'] }}` turns `<` into `&lt;` and so on, so a description like `<b>Drafted</b>` (our test uses one) prints as text instead of becoming HTML. `{!! $x !!}` prints *without* escaping. Only use it for HTML you built yourself, never for anything a user typed. That's the server-side version of the XSS protection React gives you automatically.

**Close relatives:** `@isset`, `@empty`, `@forelse … @empty … @endforelse` (a loop with an "if empty" part), `{{-- comments --}}` (left out of the output), components (`<x-alert>`), and `@include('partial')`. Our reminder emails (lesson 12) are Blade too: `resources/views/mail/`.

## Things I hit (worth remembering)

**Mass assignment.** My first test run had 11 failures from one cause: `new Invoice(['notes' => …])` threw `MassAssignmentException`. Laravel only fills fields listed in `#[Fillable]`. That's the protection that stops a request from setting `total_cents` or `status` just by sending them. The fix was to allow only `notes`. Everything else on an invoice is set by the actions with `forceFill`, never from request input.

**An 893 KB one-page PDF.** The first PDF worked, but it was huge, because dompdf embedded the *entire* DejaVu font. Turning on **font subsetting** (embed only the letters actually used) brought it to 26 KB. A size check is cheap and catches this: clients' email systems reject big attachments.

**I almost shipped a form bug.** In the matter form I deleted the `flat_fee` field from the form data *before* the code that read it, so the fee would never have been sent. I caught it re-reading my own diff. That's why you should read the diff before every commit, even your own.

**Two working folders, two databases.** You had unfinished work in your checkout, so I worked in a **git worktree** (`.worktrees/m5`): a second folder with its own branch, sharing the same repository. It also got its own database (`alison_burgess_m5`), so seeding demo data couldn't touch yours. One catch: the browser preview tool reads its launch config from your main folder, and its first start served *your* checkout. I noticed by checking which folder the server process was running in.

## Not in this part
- **Payments and "who owes what"** (part 3): recording payments (amount, date, method), the *Partially paid* and *Paid* statuses, and the accounts-receivable view. Voiding will then also require "no payments yet".
- **Emailing invoices** from the app (today: download the PDF and attach it yourself).
- Adding single items to an existing draft, discounts or write-offs, late fees.
- **CPCS time export** (P1-6) and **trust / retainer accounting** (P1-5, needs review by a lawyer or accountant).
- Letting paralegals record expenses (today: billing people only, because expenses are financial information).

## Your turn
No new slice this time. Your **pro bono hours report** from lesson 15 is M5's hand-written piece. When you start it, we'll do it together one file at a time.

## Interview questions
- *Why not number invoices when they're created?* — Drafts get deleted, which leaves gaps. Number at issue time, under a lock, with a unique constraint.
- *A customer's address changes. What happens to their old invoices?* — Nothing: issued documents store a snapshot of the address, not a link to the live record.
- *How do you stop the same work being billed twice?* — Mark items with the invoice they're on (and lock them in the transaction that bills them). Unbilled = no invoice. Voiding or removing clears the mark.
- *Delete vs void?* — Delete for things that never officially existed (drafts). Void for things that did: the record stays, marked cancelled, with who, when and why.
- *How would you generate PDFs in a web app?* — Render HTML on the server (a template) and convert it with a library (dompdf, or a headless browser for complex CSS). Watch file size (font subsetting) and never trust user text without escaping.
