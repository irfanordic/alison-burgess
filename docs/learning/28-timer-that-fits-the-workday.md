# Lesson 28 — A timer that fits a lawyer's day (UX review fix)

## Why this matters to a law firm

*(Simplified for understanding. It's not legal advice.)*

Most lawyers who bill by the hour record time in **tenths of an hour** (6 minutes = 0.1 h). Bar associations and courts expect time records to be **contemporaneous**: written down when the work happens, not reconstructed at the end of the month. If a fee is challenged, or a court reviews a fee petition (common in guardianship and estate work), the judge asks how the hours were recorded. Records made at the time count for much more than guesses.

Our product spec turns that into a goal: **at least 90% of time logged on the day the work happened** (`docs/PRD.md`, §3). Every bit of friction in the timer works against it. The UI/UX review found four:
1. The only Start button was on the matter page, four cards down.
2. Starting another matter meant going back to stop the first one ("Stop it first").
3. What you typed in the stop panel vanished if you clicked away.
4. There was no way to say "I forgot to start it 20 minutes ago", and no pause for an interrupting phone call.

## What we built
- **Start from anywhere.** When no timer runs, the top bar shows **Start timer**. Its panel focuses a matter search right away. The matter page also has a Start button in its header.
- **Switch timer here.** On a matter, when your timer is running somewhere else, one button opens the panel in "switch" mode: *First log the time on A… then the timer starts on B.*
- **The description saves as you type** (after a short pause in typing). Close the panel, reload or open your phone, and it's still there.
- **Pause / Resume**, and **Correct time** ("it's been 0:45"). Both live on the server, so they show on every device.
- **A preview of what will be logged:** `0:07:12 → logs 0.2 h (rounded up)`, using the firm's own rounding rule. Plus the **Billable** box, which is greyed out for pro bono matters.
- **A confirmation after stopping:** "Logged 0.3 h on 2026-0012 · View". Screen readers announce it too.
- The browser tab shows the time (`0:42 · Matter · Alison Burgess`, or `⏸` when paused), so you notice a forgotten timer from other tabs.
- A timer left on for over 24 hours no longer has to be thrown away: correct the time, then stop.

## Concepts

### A migration that adds columns *and* fixes existing rows
`2026_11_05_090000_add_pausing_to_timers_table.php` adds `running_since` and `accumulated_seconds`. Timers that are running when you deploy need a sensible value, so the migration also **backfills** (fills in existing rows): `running_since = started_at`, meaning "they've been running since they started". Without that line, every running timer would look paused the moment the deploy finished.

**Why this matters:** migrations run once on every database: yours, staging, production. Teams always ask "what happens to the rows that already exist?" A new column with no default and no backfill is a classic cause of production bugs that never showed up locally, because your local database was empty.

### Modelling pause without losing the date
The time entry is dated by **when the work started** (`started_at`, in Boston time). If pausing had simply moved `started_at`, work begun at 11:50 PM and resumed after midnight would jump to the next day. So `started_at` keeps its meaning, and two new fields carry the pause:

```
elapsed = accumulated_seconds + (now − running_since)     // running_since is null while paused
```

Pause adds the current stretch into `accumulated_seconds` and clears `running_since`. Resume sets `running_since = now`. See `Timer::pause()`, `resume()` and `correctElapsed()`.

### "Debounced" autosave
Saving on every keystroke would send 40 requests for one sentence. **Debouncing** means waiting until typing pauses (here 600 ms), then sending one request. Each keystroke cancels the waiting save and starts a new wait. A second safety net saves on close, in case the panel closes mid-typing.

### Telling the rest of the page: custom browser events
The top-bar widget and the matter page are separate React components. Neither is inside the other. They talk through **custom events** on `window`:
- `announceTimer(timer)`: "the timer changed". Every timer button updates.
- `openTimerPanel(matter)`: "open the panel, switching to this matter". It's used by the **Switch timer here** button.

This is the trick lesson 15 (time tracking) used for start/stop, extended.

### `aria-live`: announcing things that appear
A sighted user sees "Logged 0.3 h" appear. A screen-reader user hears nothing unless that text sits in a **live region** (`role="status"`, which implies `aria-live="polite"`). The region has to exist on the page *before* the message is put in it. That's why the widget always renders an empty `<div role="status">`.

## 🔦 Syntax spotlight: `setTimeout` + cleanup in `useEffect`
**What it is:** the React pattern behind the debounced autosave.

```tsx
useEffect(() => {
  if (description === lastSaved.current) return;       // nothing new to save
  const save = setTimeout(async () => {
    await send("PUT", "/api/timer", { description });
    lastSaved.current = description;
  }, 600);
  return () => clearTimeout(save);                       // a newer keystroke cancels this save
}, [description]);
```

React re-runs the effect whenever `description` changes. Before running it again, React calls the function the previous run **returned** (the "cleanup"). Here that cancels the save that was still waiting. Only the last keystroke's timer survives long enough to fire.

**`useRef` vs. `useState`:** `lastSaved` is a ref because changing it shouldn't re-draw anything. It's a note to ourselves, not something on screen.

## Your turn
No new slice in this step. You still have **"Unfile"** (lesson 18/19) and the **onboarding checklist** (lesson 27).

## Interview questions
- *What's debouncing, and how is it different from throttling?* Debounce waits for a pause, then runs once (autosave, search-as-you-type). Throttle runs at most once per interval while events keep coming (scroll handlers).
- *Why keep a running timer on the server instead of in the browser?* It survives refreshes and closed laptops, shows on every device, and the server's clock decides the elapsed time, not a browser clock that might be wrong.
- *A migration adds a NOT NULL column to a big table. What can go wrong?* Existing rows have no value: the migration fails, or the app misreads them. Add a default or a backfill, and on very large tables consider doing it in batches.
- *How do you make a dynamic status message accessible?* Put it in a live region that exists before the message is set, and use `polite` unless it truly needs to interrupt.
