# Lesson 25 — Accessibility pass (M7, part 6)

## Why it matters here

*(Simplified for understanding. It's not legal advice.)*

Some of Alison's colleagues, clients' family members and future staff will use a screen reader, a keyboard only, voice control, or zoom the page to 400%. Courts and public agencies are held to **WCAG 2.1 AA** (the Web Content Accessibility Guidelines). Law firms serving the public are increasingly expected to meet it too, and the ADA has been applied to websites in US courts. The PRD sets the bar: **WCAG 2.1 AA: keyboard navigation, contrast, screen-reader labels** (§11).

Accessible design also helps everyone: clear focus rings, readable contrast in a sunny courthouse hallway, and pages that work on a tiny phone.

## How we checked
1. **axe**, the standard automated checker, on all 27 pages: logged in as the demo owner, at desktop and phone size. It also covered states a page load doesn't show: the account and phone menus open, and forms showing validation errors.
2. **Keyboard walkthrough**: Tab through the dashboard and a matter page, checking that the first stop is the skip link and that every focused element shows a visible ring.
3. **Reflow**: every page at **320 px wide** (WCAG 1.4.10). This is what 400% zoom on a laptop looks like. Nothing may scroll sideways, except things that are meant to, like wide tables.
4. **Page titles**: every page has its own `<title>` (WCAG 2.4.2). They all did already.

Automated tools find roughly a third to a half of accessibility problems. The rest needs people. Before the pilot, try one real session with VoiceOver (iPhone: Settings → Accessibility → VoiceOver), or with NVDA on Windows.

## What we found and fixed

| Problem | Who it hurts | WCAG | Fix |
|---|---|---|---|
| No "skip to content" link: 16 sidebar links before the page, on every page | Keyboard and screen-reader users | 2.4.1 | A **Skip to main content** link, invisible until you press Tab |
| Account menu was named "Account menu" but shows "Sam Ortiz" | Voice-control users ("click Sam Ortiz" did nothing) | 2.5.3 | The spoken name now starts with the visible name |
| Wide tables and the pipeline board scroll sideways but couldn't get keyboard focus | Keyboard users couldn't scroll them | 2.1.1 | `tabIndex={0}` plus a label, so arrow keys scroll them |
| Matter page card titles ("Deadlines", "Tasks"…) weren't headings; a heading jumped from h1 to h3 | Screen-reader users, who jump between headings | 1.3.1 | Card titles are now `<h2>` |
| Two search boxes on /search with the same landmark name | Screen-reader users choosing a landmark | best practice | "Quick search" and "Search everything" |
| Grey text on light grey was 4.34:1 | Low vision, bright sunlight | 1.4.3 (needs 4.5:1) | The grey (`--muted-foreground`) is a little darker everywhere |
| Dashboard 67 px too wide at 320 px | People who zoom; small phones | 1.4.10 | Rows wrap; a grid column may shrink (`min-w-0`) |

**Already good:** `lang="en"` on the page, labelled form fields with errors linked by `aria-describedby`, animations switched off for people who turn on "reduce motion", focus rings on buttons and inputs, and unique page titles.

**Left as is:** the open account menu sits outside the page's landmark regions. Pop-up menus are attached to the edge of the page so they can float above everything; that's normal and screen readers handle it. It's a "best practice" note, not a WCAG failure.

## Run the check yourself
```bash
# with the backend and frontend running, and the demo data loaded
cd frontend
pnpm exec playwright install chromium   # once
pnpm a11y
```
It prints every problem with the page and the element, and exits with an error if there are any, so it could join CI later (CI would need the backend running too).

## Concepts

### The accessibility tree
Browsers turn your HTML into a second, simpler tree for assistive technology: each thing gets a **role** (button, link, heading, textbox), a **name** ("Log in") and a **state** (expanded, invalid). Screen readers read that tree, not the pixels. Most fixes above are about making that tree true:
- a heading that *looks* like a heading should *be* one (`<h2>`);
- a button's name should match its visible text.

### Semantic HTML first, ARIA second
`<button>`, `<a href>`, `<h2>`, `<label>`, `<main>` and `<nav>` come with the right role and keyboard behaviour built in. ARIA attributes (`aria-label`, `role="region"`) are for the gaps. **No ARIA is better than wrong ARIA.** Our account-menu bug was an `aria-label` that *replaced* a perfectly good visible name.

### `sr-only`: visible to screen readers, hidden from eyes
```tsx
<span className="sr-only sm:not-sr-only">{name}</span>  {/* on phones only the initials show; the name is still spoken */}
<span className="sr-only">, account menu</span>        {/* extra context for screen readers only */}
```
`sr-only` hides text visually but keeps it in the accessibility tree. The opposite, `aria-hidden`, keeps something visible but silent. We put that on the initials circle, so a screen reader doesn't read out "S O".

### Contrast ratios
Contrast is measured from 1:1 (same colour) to 21:1 (black on white). AA needs **4.5:1** for normal text and 3:1 for large text and for borders of controls. Our grey `#737373` passed on white (4.7:1) but failed on the light-grey cards (4.3:1). Changing one design token fixed it everywhere it's used. That's the point of tokens.

## 🔦 Syntax spotlight: the skip link
```tsx
<a href="#main-content" className="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 …">
  Skip to main content
</a>
…
<main id="main-content" tabIndex={-1} className="… outline-none">
```
- It's the **first** element in the page, so the first Tab reaches it.
- `sr-only` hides it, and `focus:not-sr-only` shows it while it has keyboard focus.
- `href="#main-content"` jumps to the element with that id.
- `tabIndex={-1}` lets `<main>` *receive* focus from the link (so the next Tab continues inside the page) without adding it to the normal Tab order. `outline-none` avoids a big ring around the whole page.

## Your turn
Still waiting from earlier milestones: **"Unfile"** (lesson 18/19). M7's own slice comes later (the onboarding checklist).

## Interview questions
- *What does WCAG AA require, in short?* Text alternatives, everything usable from a keyboard, visible focus, enough contrast (4.5:1 for normal text), content that reflows at 320 px, clear labels and errors, and correct roles and names for assistive technology.
- *Can automated tools prove a site is accessible?* No. They catch maybe a third to a half of issues: contrast, missing labels, invalid ARIA. Keyboard and screen-reader testing by people finds the rest.
- *When would you use `aria-label`?* When an element has no visible text (an icon-only button). If there's visible text, let it be the name, or include it at the start of the label.
- *Why is `tabIndex` greater than 0 a bad idea?* It overrides the natural order of the page, so focus jumps around unpredictably. Use 0 (add to the natural order) or -1 (focusable by code only).
- *What's a landmark?* A region role, like `main`, `nav`, `banner` or `search`. Screen-reader users can jump straight between them, a bit like a table of contents.
