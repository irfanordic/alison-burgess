# Lesson 31 — Tabs on the matter page (UX fix)

## Why this matters to a law firm

*(Simplified for understanding. It's not legal advice.)*

A **matter** is one client's legal job: one guardianship, one estate, one commitment case. The matter page is where a lawyer or paralegal lives all day. They open it to answer one question at a time:
- "When is the next court date?"
- "What's left for me to do?"
- "Did the medical certificate come in?"
- "How much time have we billed?"

The old page showed **everything at once**: eight cards stacked on top of each other, about 3,100 pixels tall on a laptop. The most dangerous item, a deadline nobody has confirmed, could sit two screens away from the person who needed to see it. On a phone the Stage and Details cards were at the very bottom, after all eight.

Missed deadlines are one of the most common reasons lawyers face malpractice claims. So the page now opens on **Deadlines & hearings** every time. The tab shows an **amber number** when a rule calculated a deadline that no lawyer has confirmed yet. You see it even when you're on another tab.

## What we built
- **Six tabs** in place of eight stacked cards: *Deadlines & hearings · Tasks · Time & billing · Documents · Emails · People*. Cards that belong together share a tab: a court date and a filing deadline are both "dates"; billing is built from time.
- **Counts on the tabs**: open tasks, documents, filed emails, people. Zero is hidden. Deadlines show the number *to confirm*, in amber, and only on open matters.
- **The tab is in the URL** (`/matters/5?tab=tasks`). Refresh, share the link, or press Back, and you land where you expect. The reminder bell sends task reminders straight to `?tab=tasks`.
- **Old links still work**: `?tab=hearings` opens Deadlines & hearings, `?tab=billing` opens Time & billing.
- The page went from about **3,100px** to about **1,000px** tall on the demo guardianship matter.

Files: `frontend/src/lib/matter-tabs.ts` (the rules, with tests), `…/matters/[id]/matter-tabs.tsx` (the tabs), `…/matters/[id]/page.tsx` (what goes in each tab).

## Concepts

### Progressive disclosure
**Progressive disclosure** means showing what most people need first and putting the rest one click away. It isn't hiding things: every card is still there, and the counts tell you what's behind each tab without opening it. The opposite, everything on one page, feels complete, but people stop reading past the first screen.

### The URL as the place state lives
**State** is anything the screen remembers ("which tab is open"). You could keep it in React with `useState`, but then a refresh forgets it and you can't send a colleague a link to the Tasks tab. Putting it in the URL's **query string** (the `?tab=tasks` part) gives you refresh, sharing and bookmarks for free. Rule of thumb: if someone might want to link to it, put it in the URL.

### `replaceState` vs `pushState`
Both change the URL without loading a new page. `pushState` adds a history entry, so Back goes to the previous tab. `replaceState` swaps the current entry, so Back leaves the matter. We use `replaceState`: clicking through four tabs and then pressing Back four times to leave would be annoying. Next.js notices either one, and `useSearchParams()` updates.

### Hidden vs. unmounted
A hidden tab can be **unmounted** (removed from the page) or **hidden** (still there, just not shown). Unmounting is lighter, but everything inside is thrown away: a half-typed task, a file mid-upload, a timer's display. We pass `keepMounted` so hidden tabs keep their state, and the browser applies the `hidden` attribute to them.

### Accessible tabs come from a library
Real tabs have rules: `role="tablist"`/`"tab"`/`"tabpanel"`, `aria-selected`, arrow keys to move between tabs, Enter to open one. Getting all of that right by hand is easy to get wrong (see lesson 25). We use **Base UI's `Tabs`** (already installed) and only add styling. The number on a tab is `aria-hidden`, and screen readers hear ", 2 open" instead, because "Tasks 2" on its own means nothing.

## 🔦 Syntax spotlight: `as const` and `(typeof X)[number]`
```ts
export const MATTER_TABS = ["deadlines", "tasks", "time", "documents", "emails", "people"] as const;
export type MatterTab = (typeof MATTER_TABS)[number];
```
Without `as const`, TypeScript sees `string[]`: any string is allowed. With it, the array is read-only and each item keeps its exact value. `typeof MATTER_TABS` gets the array's type, and `[number]` means "the type of any item in it", which is `"deadlines" | "tasks" | …`. The list of tabs is written **once**. Add a seventh tab to the array and the type updates, so a typo like `"task"` is a compile error everywhere.

## Your turn
No new slice in this step. Your onboarding checklist PR (lesson 27) is still open for review.

## Interview questions
- *When would you use tabs instead of one long page?* When people come for one section at a time and the sections are independent. Avoid them when people need to compare across sections side by side.
- *Where should UI state like "selected tab" live?* In the URL if it should survive a refresh or be shareable; in component state if it's throwaway (a dropdown being open).
- *Why use a component library for tabs?* Keyboard and screen-reader behavior is a spec with many details. A tested library gets them right; you spend your time on what's specific to your app.
