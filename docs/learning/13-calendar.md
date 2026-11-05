# Lesson 13 — The calendar (M3, part 4)

## The law behind it, in plain English

*(Simplified for understanding. It's not legal advice.)*

**Hearings and meetings.** A **hearing** is a session in front of a judge (or a magistrate) where each side speaks and the judge decides something. The commitment hearing decides whether Jordan Avery can be kept in the hospital; the guardianship hearing decides whether Elena Rivera needs a guardian. The court tells the lawyers when and where in a **notice** ("Hearing: November 4 at 9:30 AM, Harborview Behavioral Hospital, hearing room 2"). Commitment hearings are often held **at the hospital itself**, because the person can't leave. A **meeting** is the lawyer's own appointment: visiting a client, talking to a doctor, going through papers with a family member.

**Deadlines vs hearings.** A deadline is "by this day" (file the affidavit by Nov 9). A hearing is "be here, at this time" (Nov 4 at 9:30). Missing either is serious. Missing a hearing can mean the judge decides without you, and your client loses without having been heard.

**Why a lawyer needs a calendar view.** The dashboard answers *"what's urgent?"*. The calendar answers *"what does my week look like?"*: can I take a new commitment case on Thursday when I already have two hearings? Is the guardianship hearing before or after the doctor's report is due? Seeing deadlines, hearings and tasks **side by side** shows clashes that separate lists hide.

**Cancelled, not deleted.** Hearings get **continued** (postponed) all the time, for example when a doctor isn't available. In a case file, *"the Nov 4 hearing was cancelled and moved to Nov 12"* is part of the story, which is why cancelling keeps the old entry (greyed out, under "Past and cancelled") and the audit log records the move.

---

## What we built
- **Hearings & meetings** on every matter: type, what, date, optional start/end time, where. You can schedule, reschedule and cancel. All of it is audit-logged.
- **`GET /api/calendar?from=…&to=…`**: deadlines, hearings/meetings and open tasks on open matters, as one list sorted by day and time (at most 62 days per request).
- **The calendar page** (`/calendar`): month and week views on tablets and desktops, a day-by-day list on phones. **Today** sits between the previous and next arrows.
- **Dashboard**: today's and this week's hearings appear with their time and place. A *past* hearing is not "overdue", so it doesn't show.
- **Vitest**, the frontend test runner the PRD picked, with 10 tests for the calendar date maths. CI now runs `pnpm test`.

## Concepts

### Wall-clock time vs a moment in time
There are two kinds of "time":
- An **instant**: *one exact moment for the whole world*. "The email was sent at 14:02:17 UTC." We store these as `timestampTz` (for example `created_at`).
- A **wall-clock time**: *what the clock on the wall says, in a place*. "The hearing is at 9:30 AM", meaning in Boston, whatever the date and whatever daylight saving is doing.

A hearing is the second kind. If we stored it as an instant (9:30 Boston = 13:30 UTC in October, but 14:30 UTC in November after clocks go back on **Nov 1, 2026**), one wrong conversion would show it an hour off. So we store **`date` + `time`** exactly as written on the court notice, and the firm's time zone says where that clock hangs. `test_the_time_is_stored_exactly_as_entered` checks 9:00 stays 9:00 on both sides of the daylight-saving change.

**Rule of thumb:** use an instant for *when something happened*; use a date + wall-clock time for *when something is scheduled to happen in a place*.

### Date maths in UTC
`lib/calendar.ts` does "add one day" in **UTC**. In local time, the day clocks go back is 25 hours long, so "now + 24 hours" can land on the same date and the calendar shows a day twice. A date-only value has no time zone, and UTC has no daylight saving, so UTC is safe. There's a test for exactly this.

### The URL is the state
The month and view live in the URL: `/calendar?view=week&date=2026-11-04`. So:
- **Back/Forward** work, refreshing keeps your place, and you can send someone a link to "the week of Nov 4".
- The page is a **server component**: no client-side state to keep in sync, and the arrows are plain links.

### One screen, two layouts
A 7-column grid is unreadable at 375px (about 50px per day). Rather than squeezing it, phones get a **different layout**: a list of the days that have something on them. Both are in the HTML; CSS (`hidden md:block` / `md:hidden`) shows one. Hidden elements are also invisible to screen readers, so nobody hears things twice.

### A PHP trap: `+` on arrays keeps the left side
The calendar endpoint builds each row as `$base + $extra + $defaults`. For arrays, PHP's `+` **keeps the value from the left** when both sides have a key. My `$base` already had `'starts_at' => null`, so every hearing's real time was silently dropped. Hearings had no times and were sorted wrong. A test caught it (the expected order didn't match). The fix: defaults go **last**, so they only fill gaps. Similar looking operators in other languages (JavaScript's `{...a, ...b}`) keep the **right** side. Know which one your language does.

### Adding a dev tool is a team decision
Vitest is a **dev dependency** (`pnpm add -D`): it's used to build and test, and never shipped to users. Adding it touched three files, which you'll see in the diff:
- `package.json` + `pnpm-lock.yaml`: the dependency and a `test` script. The lockfile pins exact versions, so CI installs the same thing.
- `vitest.config.ts`: which files are tests.
- `.github/workflows/ci.yml`: a new **Unit tests** step. A test that CI doesn't run gets forgotten and quietly breaks.

### A test for the demo data
`DemoSeederTest` runs the whole seeder in the test database. Demo data is the first thing a new person (or the design partner) sees. If a change breaks the seeder, it's better to find out in CI than in the middle of a demo.

## 🔦 Syntax spotlight: `Intl.DateTimeFormat`

**What it is.** The browser's (and Node's) built-in way to turn a date into readable text in any language and time zone. No library needed.

```ts
// src/app/(app)/calendar/page.tsx
const monthTitle = new Intl.DateTimeFormat("en-US", { month: "long", year: "numeric", timeZone: "UTC" });
monthTitle.format(new Date("2026-11-01"));   // "November 2026"

const dayTitle = new Intl.DateTimeFormat("en-US", { weekday: "long", month: "long", day: "numeric", timeZone: "UTC" });
dayTitle.format(new Date("2026-11-04"));     // "Wednesday, November 4"
```

**How it works.** The first argument is the **locale** (language and region: `"en-US"`, `"en-GB"`, `"es"`). The second lists which parts to show (`weekday`, `day`, `month`, `year`, `hour`…) and how (`"long"`, `"short"`, `"numeric"`), or a shortcut like `{ dateStyle: "medium" }`.

**Why `timeZone: "UTC"` on date-only values:** `new Date("2026-11-04")` means *midnight UTC*. Formatted in Boston's time zone, that's 7 PM on **Nov 3**, one day early. A hearing date shown a day early is a real-world disaster, so date-only values are always formatted in UTC (the lesson's "date maths in UTC").

**Performance tip:** create formatters once, at the top of the file, and reuse them. Creating one is relatively slow, and calling `.format()` is fast.

**Close relatives:** `Intl.NumberFormat` (our `formatMoney()` in lesson 15: `{ style: "currency", currency: "USD" }`), `Intl.RelativeTimeFormat` ("in 3 days"), `.formatToParts()` (each piece separately, for custom layouts), and `date.toLocaleDateString()` (a quick one-off version).

## Not in this part (possible follow-ups)
- **Reminders for hearings** (the reminder job covers deadlines and tasks).
- Google Calendar sync (P1-9 in the PRD).
- Hearings on **closed** matters don't show on the calendar.

## M3 is complete 🎉
Deadlines engine → tasks and dashboard → reminders → calendar. Two things are still open before the design partner relies on deadlines:
1. **Your turn** (lesson 09): mark a deadline done, which also takes it off the dashboard and stops its reminders.
2. **Legal verification** of the starter rules and the Saturday-holiday question (lesson 09, "Before this ships").

## Interview questions
- *How would you store a court hearing's time?* — As a date plus a local wall-clock time, with the location's time zone known, because it's scheduled in a place, not at a global instant.
- *Why do date arithmetic in UTC?* — No daylight-saving jumps, so "add a day" is always 24 hours and lands on the next date.
- *Why put UI state like the current month in the URL?* — Shareable, bookmarkable, works with Back/Forward and refresh, and needs no client-side state.
- *How do you make a calendar usable on a phone?* — Switch to an agenda/list layout instead of shrinking a grid.
- *What does `+` do on PHP arrays?* — A union that keeps the left side's value for duplicate keys (unlike `array_merge`, which keeps the right side for string keys).
