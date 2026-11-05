# Lesson 31: The marketing page

The old home page was a placeholder: a title, two buttons and an "is the API up?" check. We replaced it with a full public marketing page that tells a visiting lawyer what Alison Burgess is, who it's for, and why to trust it. It has ten sections, and each one lives in its own file so you can redesign them one at a time.

## What we built

| File | What it is |
|---|---|
| `src/app/(marketing)/layout.tsx` | The frame for public pages: header, footer, skip link, and the Newsreader font. |
| `src/app/(marketing)/page.tsx` | The home page (`/`). It only lists the sections in order. |
| `src/components/marketing/section.tsx` | Shared pieces: `Section`, `SectionHeading`, `Container`, `Logo`, `CtaLink`. |
| `src/components/marketing/mocks.tsx` | Product pictures drawn in HTML (dashboard, deadline, pipeline, invoice). |
| `src/components/marketing/*.tsx` | One file per section: `hero`, `problem`, `features`, `how-it-works`, `practice-areas`, `security`, `design-goals`, `pricing`, `faq`, `final-cta`, plus `site-header` and `site-footer`. |
| `src/app/globals.css` | Two new theme tokens: `font-serif` (Newsreader) and a fixed `navy` colour. |

The page, top to bottom:

1. **Hero**: the headline, the main button, and a picture of the dashboard.
2. **Problem**: the pain a solo lawyer feels today.
3. **Features**: three big "spotlights" (deadlines, pipelines, billing), then a grid of smaller features.
4. **How it works**: three steps, from first call to final invoice.
5. **Practice areas**: the four kinds of law, each with its default pipeline stages.
6. **Security**: the confidentiality promises, on a navy background.
7. **Design goals**: the targets we hold ourselves to, and what we deliberately leave out.
8. **Pricing**: *placeholder*, free during the pilot.
9. **FAQ**: questions lawyers actually ask.
10. **Final call to action**, then the footer.

## The law and business behind it, in plain English

A marketing page for lawyers has to be **more careful than most**, for three reasons.

**1. Lawyers read claims like contracts.** Our visitor reads for a living. If the page says "hosted in the US" or "encrypted at rest", she will assume it is literally true, and she may have to tell her malpractice insurer or a client that it is. So every security claim on the page comes from the PRD's requirements (§10) and must be true in production before launch. Advertising something false can also break consumer-protection law: in Massachusetts that's **Chapter 93A**, which bans "unfair or deceptive" business practices. That's why the Features section lists only what the app really does today (the P0 list). Ideas like online intake forms or card payments are *P1* and stay off the page until they ship.

**2. No made-up testimonials.** Many marketing pages show quotes from happy customers. We don't have any yet, and inventing them is deceptive. Since 2024 the US Federal Trade Commission (FTC) has had a rule that specifically bans fake reviews. Instead, the "Design goals" section shows our **targets** ("under 3 minutes to open a matter") clearly labelled as goals, not results. When the pilot lawyer agrees to give a real quote, that's the place to add it.

**3. Saying what we *don't* do builds trust.** The "deliberately leave out" box mentions three things:

- **AI drafting.** The American Bar Association (the national lawyers' organisation) published *Formal Opinion 512* in 2024. It says lawyers using AI must protect client confidences, check the output, and sometimes tell the client. A careful lawyer is reassured to see we're not rushing into it.
- **Holding client money.** Money a client pays in advance (say, $3,000 for future work) isn't the lawyer's yet. It must sit in a special bank account called a **trust account** or **IOLTA** account, and mistakes with it can cost a lawyer her licence. We only *record* payments.
- **Court e-filing.** Sending documents to the court electronically. She keeps doing that herself.

The footer also says **"Software, not a law firm."** Only licensed lawyers may give legal advice, and doing it without a licence is called the *unauthorized practice of law*. Our deadline calculator helps a lawyer, but the lawyer remains responsible for checking it against the statute, so we say so.

*Example:* Dana, a fictional solo lawyer, reads "Court deadlines that count themselves", then opens the FAQ "Can I trust the computed deadlines?" and learns that every deadline stays *Unconfirmed* until she checks it. That honest answer is what makes her click "Create your firm account".

## Concepts

| Concept | Plain-language version | Interview phrasing |
|---|---|---|
| **Route group** | A folder in `src/app` whose name is in parentheses, like `(marketing)`. It groups pages under a shared layout **without** adding to the URL, so `(marketing)/page.tsx` is still `/`. We already had `(app)` for logged-in pages; now public pages get their own frame. | "Route groups let marketing and app pages have different layouts at the same URL level." |
| **Static rendering** | A page that needs no data from a request can be built **once**, at build time, and served to everyone as a plain file. The old home page called the API, so it couldn't be. The new one calls nothing, and `pnpm build` now shows `○ /` (static). | "Marketing pages should be static: cacheable on a CDN, fast for SEO." |
| **Component per section** | Each band of the page is its own component. To redesign the pricing section you open `pricing.tsx`, and nothing else can break. To reorder the page you move one line in `page.tsx`. | "Composition: the page is a list of independent sections." |
| **Data arrays + `.map()`** | The text for repeated things (features, FAQs, plans) lives in an array at the top of the file, and the JSX loops over it. To add an FAQ you add an object, not more HTML. | "Separate content from markup." |
| **HTML mockups instead of screenshots** | The product pictures are real HTML. They stay sharp on any screen, load instantly, and are easy to update when the app changes. `role="img"` plus `aria-label` makes a screen reader say one sentence instead of reading every fake row. | "Decorative UI illustrations are exposed as a single labelled image to assistive tech." |
| **`<details>` / `<summary>`** | A built-in HTML element that opens and closes on click: our FAQ accordion and mobile menu. It works with the keyboard and screen readers, with **zero JavaScript**. | "Prefer native elements before reaching for a client component." |
| **Loading a font where it's used** | Newsreader is loaded in the marketing layout, not the root layout, so logged-in app pages don't download it. | "Scope assets to the routes that need them." |

## 🔦 Syntax spotlight: `.map()` with a `key` in JSX

**What it is.** The standard way to turn an array of data into a list of elements in React.

```tsx
// src/components/marketing/faq.tsx
const questions = [
  { q: "Is it only for Massachusetts?", a: "For now, yes. …" },
  { q: "Can I trust the computed deadlines?", a: "Every deadline shows …" },
];

{questions.map(({ q, a }) => (
  <details key={q}>
    <summary>{q}</summary>
    <p>{a}</p>
  </details>
))}
```

**How it works.** `.map()` is plain JavaScript: it calls the arrow function once per item and returns a new array of what it returned. Here each item becomes a `<details>` element, and React renders an array of elements as siblings. The `({ q, a })` part *destructures* each object, pulling out its `q` and `a` fields.

**Why `key`?** When the list changes, React compares the old and new lists to decide what to update. `key` is each item's name tag. It must be **unique among siblings** and **stable** (the same item keeps the same key). We use the question text because it's unique. Database records use their `id`.

**What happens without it.** React warns in the console ("Each child in a list should have a unique key"), and on lists that change it can mix up items, for example keeping one row's open/closed state on a different row.

**Gotchas:**
- Don't use the array index (`key={i}`) for lists that can be reordered or filtered. The index moves with the position, not the item.
- The key goes on the **outermost** element returned from the map, not on something inside it.

**Close relatives:** `.filter()` (keep only some items) and `.slice(0, 3)` (just the first three) are often chained before `.map()`.

## How to check it yourself

1. `pnpm dev` in `frontend/` and open http://localhost:3000. **Predict first:** which section comes right after the hero?
2. Click "Pricing" in the header. The page jumps to that section, and its heading isn't hidden under the sticky header. That's `scroll-mt-16` in `Section`.
3. Make the window narrow (or use DevTools' phone mode). The nav collapses into the ☰ menu, and nothing scrolls sideways.
4. Press **Tab** once on a fresh load. "Skip to main content" appears.
5. Run `pnpm build` and look for `○ /` in the route list. That circle means "static".

## Your turn: make the page yours

You said you'll redesign each section yourself. We'll do it together, one section and one file at a time, starting with the smallest: **the hero headline.**

**Step 1.** Open `frontend/src/components/marketing/hero.tsx`. Find the `<h1>` (around line 23). Change the sentence inside it to your own headline. Save, look at the browser, and tell me "done". I'll look at the file with you before we move on.

After that, pick the next section you want to change, and we'll go through its file the same way. Good ones to try next:

- **`problem.tsx`**: edit the `pains` array to add, remove or reword a card. You won't need to touch any JSX.
- **`page.tsx`**: reorder the sections by moving lines.
- **A bigger one:** the mobile menu stays open after you tap a link. Closing it needs a tiny client component. We'll do it with a test.

Before a public launch, these placeholders must be replaced (each one has a comment in its file):

- `pricing.tsx`: real prices (PRD Open Question 8).
- `problem.tsx`: a source for the "fifth of the workday" figure.
- `security.tsx`: confirm every claim is true in production.
