# Lesson 11 — Loading states

The app now tells people what's happening while they wait. The designs were picked from a page of options: **A · Markings** for the panda loader, **plain rings** in buttons, and **pulse** for skeletons.

## The business side, in plain English

A law office runs on trust and on not making mistakes twice.

- **Double clicks make double records.** Picture Dana, a paralegal (fictional), clicking **Confirm this date** on a court deadline. The screen doesn't react, so she clicks again. Without a busy state, the server could receive two confirmations: two audit-log entries and, for some actions, two records. The **audit log** is the firm's permanent record of who did what and when. Lawyers may have to show it to a court or a bar regulator, so it should say exactly what happened, once. A button that disables itself and shows a spinner the moment it's clicked prevents this.
- **Silence feels like failure.** If a page shows nothing for two seconds, people assume it broke and refresh, which starts the wait over. Clients of this firm are often elderly or going through a stressful court case. A calm, clear "loading" signal matters more for them than for a tech-savvy user.
- **Waiting is expensive.** Lawyers often bill by the hour, but time spent staring at a blank page isn't billable to anyone. An app that feels quick is one they keep using instead of going back to folders.

## What we built

| Kind of wait | Component | Where |
|---|---|---|
| Whole screen has nothing yet | `PandaLoader` (the logo's markings light up in turn) | Invitation link page |
| A button is working | `Spinner` next to the busy label ("Saving…") | Every button that shows a busy label, including sign-in and register |
| A page's data is loading | Skeletons: `TableSkeleton`, `DetailSkeleton`, `FormSkeleton`, `CardsSkeleton`, `BoardSkeleton` | Every page's `<Suspense fallback>` |
| Moving between pages | `NavigationProgress`: a thin navy bar at the top | Root layout, so every page |

All of it lives in `frontend/src/components/loading/`.

## Concepts

| Concept | Plain-language version | Interview phrasing |
|---|---|---|
| **Skeleton screen** | Grey placeholders shaped like the real content. The page keeps its layout, and content drops into place instead of replacing a blob. Feels faster even when it isn't. | "Skeletons for content with a known shape; spinners for short actions." |
| **Layout shift** | Things on the page jumping around as content loads. Our table skeletons use the real column headings so the table doesn't move when rows arrive. | "We avoid cumulative layout shift (CLS) by reserving space." |
| **Delay before showing** | Every loader waits 300 ms (`loading-appear` in `globals.css`). Most answers arrive sooner, so nobody sees a flash. | "Debounce loading indicators to avoid flicker." |
| **Minimum display time** | Once the top bar appears, it stays at least 500 ms so it never blinks. | "Hysteresis on loading UI." |
| **`<Suspense>` + streaming** | The page sends its static parts (heading, buttons) right away and the data part when ready. `fallback` is what shows in between. | "Streaming SSR with Suspense boundaries." |
| **`instrumentation-client.ts`** | A file Next.js runs in the browser before the app starts. Its `onRouterTransitionStart` tells us a navigation began; a URL change tells us it ended. | "We hooked the router's transition-start event." |
| **`useEffectEvent`** | A function an effect can call that always sees the latest state, without re-running the effect. Used in `NavigationProgress` for `start` and `finish`. | "Separating reactive from non-reactive logic in effects." |
| **Accessible loading** | Each loader is a `role="status"` region with hidden text ("Loading matters…") for screen readers. People who turn on *reduce motion* get fades instead of spinning. | "Live regions for async state; respect `prefers-reduced-motion`." |
| **Design tokens** | The brand navy is a CSS variable (`--brand`, used as `bg-brand`), with a lighter value in dark mode. Change it once and it changes everywhere. | "Single source of truth for brand colors." |

## 🔦 Syntax spotlight: `useEffect` and its cleanup function

**What it is.** React's hook for side effects: things that reach *outside* the component, like listening for browser events, starting timers, or fetching data. The function you **return** from it is the cleanup.

```tsx
// src/components/loading/navigation-progress.tsx
useEffect(() => {
  const onStart = (event: Event) => start((event as CustomEvent<NavigationStartDetail>).detail.url);
  window.addEventListener(NAVIGATION_START_EVENT, onStart);
  return () => window.removeEventListener(NAVIGATION_START_EVENT, onStart);   // cleanup
}, []);
```

**The second argument (dependency array) decides when it runs:**
| You write | Runs |
|---|---|
| `useEffect(fn)` | after every render (rarely what you want) |
| `useEffect(fn, [])` | once, when the component appears |
| `useEffect(fn, [pathname])` | when it appears, and again whenever `pathname` changes |

The cleanup runs **before the effect runs again** and **when the component disappears**.

**Without the cleanup:** every time the component remounted you'd add *another* listener, and the old ones would keep firing on a component that's gone. That's a **memory leak**, with each event handled two, three, ten times. In development React deliberately mounts components twice to expose exactly this mistake.

**Where else:** the reminder bell clears its `setInterval`, the contact picker aborts old searches with an `AbortController`, and the timer widget (lesson 15) removes its click and Escape listeners.

**Close relative:** `useEffectEvent` (also in this file) wraps a function so an effect can call the latest version of it without re-running whenever that function changes.

## How to see it

Data usually loads too fast to notice. To slow it down:
1. `pnpm dev`, then Chrome DevTools → **Network** → throttling **Slow 4G**.
2. **Predict first:** clicking **Matters** in the sidebar, what appears, and in what order?
3. You should see the navy bar creep across the top, then the page heading, then the table skeleton, then the rows.
4. Open a contact, click **Save changes**: spinner + "Saving…", and the button can't be clicked twice.
5. macOS: *Settings → Accessibility → Display → Reduce motion*; Windows: *Settings → Accessibility → Visual effects → Animation effects* off. Reload: the spinner pulses instead of spinning.

## Your turn (optional): spinners on the two-factor buttons

On **Settings → Security**, all the buttons share one `pending` flag, so they all disable together and none shows a spinner. Adding `{pending && <Spinner />}` to each would spin *every* button at once, which is wrong.

1. In `two-factor-settings.tsx`, store **which** action is running (for example `useState<string | null>(null)` holding `"enable"`, `"disable"`…), instead of a plain `true`/`false`.
2. Show `<Spinner />` only on the button whose action matches. Keep disabling all of them while anything runs.
3. Check it in the browser with throttling on, then open a PR and I'll review it.

## Interview questions

1. When would you use a skeleton instead of a spinner? (Known shape vs unknown; content vs action.)
2. Why wait before showing a loader, and why keep it up for a minimum time?
3. How does the top progress bar know when navigation has finished?
4. What does `role="status"` do, and why is the spinner itself `aria-hidden`?
