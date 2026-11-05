# Lesson 19 — Filing emails by hand, and attachments into Documents (M6, part 2)

## The law behind it, in plain English

*(Simplified for understanding. It's not legal advice.)*

**The automatic matching will miss things.** Part 1 only suggests emails with people on **open** matters. Real practice is messier:
- Maria writes about her mother's **estate plan**, a matter that closed months ago. A will can need changes long after it's signed, and that email belongs in the old file.
- A new doctor emails about Elena before anyone has added him as a contact.
- The lawyer forwards a conversation to a colleague at another firm.

The PRD's answer: the lawyer can always **file a conversation by hand**. Part 1's acceptance criteria said exactly this ("or **file** any thread manually").

**An attachment is often the real document.** Dr. Patel doesn't mail the signed medical certificate any more. He emails a PDF. That PDF is evidence: it gets filed with the court, and months later someone may ask "is this the certificate the doctor sent, unchanged?". Saving it into Documents gives it the same treatment as any upload: a type check, a random storage name, and a **fingerprint (SHA-256)**. The fingerprint can later prove the file hasn't changed by a single byte. The audit log also records *which email* it came from.

**Who may save an attachment?** Anyone in the firm, but only from an email that has been **filed**. Filing is the mailbox owner saying "this belongs to the client's case file". From then on it's the firm's record, like a paper letter in the folder. Before filing, it's still the owner's private mail.

---

## What we built
- **Find in your Gmail** on the matter's Emails card: search your own mailbox with Gmail's own search words (`from:maria`, `hearing date`, `has:attachment`). The results are shown only to you and **nothing is stored**. **File here** saves the whole conversation and files it on the matter. It works on closed matters too.
- A conversation you dismissed ("Not related") can still be filed by hand later: you changed your mind.
- **Save to Documents** on each attachment of a filed email. The file is fetched from Gmail on the server, checked like an upload, and appears in the Documents card.
- **Replies keep coming in**: every sync also checks the conversations filed in the last 60 days for new messages, even when nobody from the matter is on them (a forward to a colleague, say).
- **Fixed**: a conversation is now always named after its *first* email ("Mom's will", not "Re: Mom's will"), whatever order Gmail hands the messages over in.

## Try it
(Same set-up as lesson 18: `GMAIL_DRIVER=fake`, Gmail connected in Settings → Email, `php artisan queue:work` running.)
1. Open **Estate plan — Elena Rivera** (closed). Nothing was suggested, because closed matters aren't matched.
2. In **Find in your Gmail**, search `from:maria`. File "Mom's doctor appointment".
3. Open **Guardianship defense — Elena Rivera** and file Dr. Patel's email if you haven't yet. Open the conversation and click **Save to Documents** next to `MPC400-Elena-Rivera.pdf`. It appears in the Documents card. You can move it into the *Medical* folder there.

## Concepts

### Make the change easy, then make the easy change
Before adding anything, I moved two pieces out of the sync, without changing what they did:
- `GmailAccessToken::for($account)`: "give me a working token, renewing it if needed";
- `StoreGmailMessage`: "save this email and its conversation".

Then I ran the part 1 tests: all 16 still passed. Only after that did the sync, filing by hand and attachment saving start using them. This is **refactoring**: changing the shape of code without changing its behaviour, with tests as the safety net. Without that step, filing by hand would have had a third copy of the token-renewal code. Copies drift apart, and one day only one of them gets a bug fix.

### Search results are not stored
`GET /emails/search` asks Gmail and sends the answer straight to your screen. No database writes. Only the conversation you click **File here** on is saved. It's the same data-minimisation idea as part 1: if you only *looked* at an email, there's no reason for the firm's database to hold it.

### Every door gets the same lock
Documents can now arrive two ways: an upload, or an email attachment. A rule that only guards one door isn't a rule. So `SaveEmailAttachment` runs the **same** validation as an upload (`File::types(DocumentController::TYPES)->max(…)`, reading the real contents). The test sends an HTML page disguised as a PDF and checks it's refused, just like the upload test does.

(It repeats a few lines of `DocumentController`'s storing code on purpose. Your "original held at" branch is changing that controller. Pulling the shared code out now would give you a merge conflict, and it's easy to tidy once your branch lands.)

### Fetching the file with someone else's token
We only store attachment *names* when syncing. Storing every attachment of every suggested email would mean storing private files nobody asked for. So **Save to Documents** downloads the file from Gmail at that moment, using the token of the **mailbox it came from**, even when a colleague clicks the button. If that mailbox has been disconnected, the app says so instead of failing strangely.

### Asking twenty questions at once: `Http::pool()`
Search results need each message's subject and sender: one Gmail request per result. Asked one after another, 15 results take 15 round trips. `Http::pool()` sends them side by side, so the whole page takes about as long as the slowest single request.

### Following conversations costs requests
Gmail's search can't say "new messages in conversation X". So for each filed conversation active in the last 60 days, the sync asks for its message list (one small request each). That's the trade-off: more requests every 15 minutes, in exchange for complete files. The 60-day window keeps it bounded. A conversation that comes back to life after that can still be filed by hand.

## 🔦 Syntax spotlight: `DB::transaction()`
**What it is:** runs a block of database work as **all or nothing**. If anything inside throws an exception, every change in the block is undone (a **rollback**). If it finishes, all of it is saved together (a **commit**).

```php
// app/Http/Controllers/EmailSearchController.php
$filing = DB::transaction(function () use ($request, $matter, $thread, $filing) {
    $filing ??= (new EmailFiling)->forceFill(['matter_id' => $matter->id, 'email_thread_id' => $thread->id]);
    $filing->forceFill(['status' => EmailFilingStatus::Filed, /* … */])->save();

    Audit::record('email.filed', $matter, metadata: [/* … */]);

    return $filing; // whatever the closure returns, DB::transaction() returns
});
```

- **Why here:** the filing and its audit entry must succeed or fail *together*. Without the transaction, a crash between the two lines would leave an email filed with no record of who filed it: the audit log would quietly have a hole.
- **It returns the closure's value**, so `$filing = DB::transaction(fn () => …)` works.
- **Exceptions undo everything**, then carry on upwards (Laravel still turns them into an error response).
- **What it can't undo:** anything outside the database. Files in storage, emails sent, calls to Google. That's why `SaveEmailAttachment` stores the file *first* and deletes it in a `catch` if the transaction fails. And it's why `DisconnectGmailAccount` calls Google's revoke *after* the transaction: a slow Google mustn't hold the database open.
- **Nested calls** are fine: an inner `DB::transaction()` becomes a *savepoint* inside the outer one.

**Relatives:** `lockForUpdate()` inside a transaction (lessons 16–17, invoice numbers and payments), `DB::afterCommit()` / `$job->afterCommit()` to queue a job only once the data is really saved.

## Things I hit (worth remembering)

**A test caught a naming bug.** I expected a conversation to be called "Mom's will", but it was called "Re: Mom's will". Gmail returns the newest message first, so the reply was stored before the original, and the code kept "the first subject *stored*" rather than "the subject of the first *email*". The fix compares dates instead of trusting arrival order. Lesson: "first" in code should mean what it means to a person, not whatever order data happens to arrive in.

**`Http::fake()` runs *every* matching stub.** I had two fake URL patterns, `…/messages/*` and `…/messages*`. A request for `/messages/m1` matches both. Laravel calls every matching stub and uses the first answer, so my second stub crashed on a request it was never meant to answer. The fix: that stub returns `null` ("not mine") when the request isn't a search.

**A busy laptop makes the dev server look broken.** With a load average of 13 (lots of other programs busy), Next.js took minutes to compile its first page, and the browser timed out. Nothing was wrong with the code. `uptime` shows the load: the three numbers are the average number of busy processes over the last 1, 5 and 15 minutes.

## M6 is complete 🎉
F8's acceptance criteria: connect with OAuth and minimum scopes ✅, suggested by participant address or filed by hand ✅, filed emails on the matter with attachments savable to Documents ✅, disconnecting removes tokens immediately ✅, testing mode for the pilot ✅. The one thing left is a **real-Gmail check** once the Google Cloud project exists (lesson 18, "Setting up real Gmail").

Next is **M7: polish and pilot**: data export, performance, an accessibility pass, a security review, a backup-restore test, demo data and onboarding.

## Your turn
✅ **Done: "Unfile"** (`EmailFilingController::unfile`). You wrote the route and the method; the tests and the button were finished together. What it taught:
- **A guard clause** (`if ($filing->status !== EmailFilingStatus::Filed) { return … 409; }`) refuses the wrong input at the top, so the rest of the method can assume a filed conversation.
- **`'label' => value` pairs**: in `forceFill([...])` the left side names the column and the right side is what to store. Swapping them is easy to do and PHP's syntax check won't catch it.
- **A test should fail when the rule breaks.** With the guard switched off, `test_only_filed_threads_can_be_unfiled` went red; with it back, green. A test that never fails proves nothing.

## Interview questions
- *What's refactoring, and how do you do it safely?* Changing code's structure without changing its behaviour. Do it in small steps, with tests that already cover the behaviour, and run them before adding anything new.
- *What does a database transaction guarantee, and what can't it roll back?* All-or-nothing for the database writes inside it. It can't undo side effects outside the database (files, emails, API calls), so those are ordered carefully or compensated in a `catch`.
- *Why fetch attachments on demand instead of storing them during sync?* Data minimisation (don't keep private files nobody asked for), storage cost, and the sync stays fast. The cost is a dependency on the mailbox still being connected.
- *How would you make 20 independent HTTP calls faster?* Run them concurrently (`Http::pool`, `Promise.all` in JS), or use the API's batch endpoint if it has one.
- *Two features accept uploaded files. How do you keep their rules consistent?* One shared rule (constants or a validation rule object) used by both, plus a test per entry point.
