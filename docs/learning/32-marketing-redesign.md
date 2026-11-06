# Lesson 32: Redesigning the marketing page with blocks from Shoogle

Lesson 31 gave us a marketing page with one component per section. It was correct and accessible, but it looked like a template: grey bands, equal boxes, nothing moving. This time we rebuilt every section around a ready-made block found on **[Shoogle](https://shoogle.dev)**, a search engine for shadcn components, and gave the page its own colour palette.

## What we built

| Section | Block (registry) | What it adds |
|---|---|---|
| Header (`site-header.tsx`) | Floating navbar pattern | Full width at the top; shrinks into a rounded "pill" once you scroll |
| Hero (`hero.tsx`) | Animated Grid Pattern, Animated Shiny Text, Blur Fade, Border Beam (Magic UI) | A faint grid where squares glow, a shimmering "Pilot" pill, a soft entrance, and a light beam running round the app window |
| New: built-in strip (`built-in-strip.tsx`) | Marquee (Magic UI) | A slowly scrolling row of real, shipped details, where most sites put customer logos |
| Problem (`problem.tsx`) | Bento Grid (Magic UI) | Four tiles of different widths, each with a small picture of the pain |
| Features (`features.tsx`) | Feature tabs (Base UI Tabs) + Magic Card (Magic UI) | Pick Deadlines, Pipelines or Billing and the picture switches; the essentials glow around your mouse |
| How it works (`how-it-works.tsx`) | Timeline (Aceternity UI) | Each step's title sticks while you scroll, and a line fills from brass to navy |
| Practice areas (`practice-areas.tsx`) | Magic Card (Magic UI) | Big cards with the pipeline stages drawn as a track |
| Security (`security.tsx`) | Shine Border (Magic UI) | A deep navy band with a sample audit log in a slowly shining frame |
| Design goals (`design-goals.tsx`) | Number Ticker (Magic UI) | The targets count up (and "0 missed deadlines" counts down) as they scroll in |
| Pricing (`pricing.tsx`) | Shine Border (Magic UI) | The open plan shines; the "later" plan is dashed and quiet |
| FAQ (`faq.tsx`) | Accordion (official shadcn, Base UI) | A real accordion with a sticky heading beside it |
| Final CTA (`final-cta.tsx`) | Animated Grid Pattern (Magic UI) | Brass squares glowing on deep navy |
| Footer (`site-footer.tsx`) | Big-wordmark footer pattern | Dark footer with "Alison Burgess" huge and faint along the bottom |

The adapted components live in `frontend/src/components/magicui/`. Each file starts with a comment naming where it came from and what we changed.

**The palette** (all in `globals.css`, checked for contrast):

| Token | Hex | Use | Contrast |
|---|---|---|---|
| `navy` | `#22406E` | Buttons, brand (unchanged) | 9.4:1 on paper |
| `navy-deep` | `#0F1E36` | Dark bands: security, CTA, footer | — |
| `paper` | `#F7F4EE` | Warm off-white instead of grey | — |
| `brass` | `#B8925A` | Decoration only | 5.8:1 on navy-deep |
| `brass-ink` | `#7A5C2C` | Brass text on white or paper | 5.6:1 |
| `brass-soft` | `#E2C48F` | Brass text on navy-deep | 9.9:1 |

Why brass? Navy and brass is the palette of law-firm letterheads, courthouses and old libraries: established and calm, and it is the opposite of the purple-to-pink gradient that makes a site look AI-generated. Headlines put one phrase in brass *italic* serif (`<em>` in a `SectionHeading` title). That one repeated flourish is what makes the page feel designed rather than assembled.

## The law and business behind it, in plain English

**1. "Free to look at" is not "free to use."** Code is copyrighted the moment someone writes it. You may only copy it if its owner gives you a **licence**, a written permission with conditions. Shoogle lists about 130 component libraries, and many of the most eye-catching blocks are in paid "Pro" kits. Copying a Pro block without buying it would be copyright infringement, the same as using a photo you found on Google. So we only took components from libraries that publish them for free use: **Magic UI** (MIT licence) and **Aceternity UI's free components**. The MIT licence basically says "use it for anything, but keep our name on it", which is why every file in `magicui/` credits its source.

**2. No fake proof.** Most SaaS hero sections are followed by a row of customer logos ("Trusted by…"). We have no customers yet, and showing logos of firms that don't use us would be a deceptive claim, which is exactly what Massachusetts Chapter 93A and the FTC's 2024 fake-reviews rule forbid (see lesson 31). Our strip lists true facts about the product instead. The design-goals numbers carry a line saying they are *targets, not measured results*.

**3. Accessibility is a legal duty too.** US courts have treated business websites as covered by the **Americans with Disabilities Act** (ADA, the federal disability-rights law), and the yardstick they use is **WCAG** (the Web Content Accessibility Guidelines). Animation is where marketing sites usually fail it: some people get dizzy or nauseous from motion (vestibular disorders). WCAG asks that motion can be turned off, so every animated block here respects the device setting **"reduce motion"**. Contrast is also part of WCAG: brass on white looks lovely but is too faint for small text, which is why we have a darker `brass-ink` for text.

*Example:* Dana, a fictional lawyer with migraines, has "Reduce motion" switched on in her phone settings. She sees the same page, with the same text and layout, but the grid squares don't flicker, the marquee stands still, the numbers show their final values and nothing slides in.

## Concepts

| Concept | Plain-language version | Interview phrasing |
|---|---|---|
| **shadcn registry** | A website that serves components as JSON files containing their source code. `pnpm dlx shadcn add <name or URL>` downloads that code *into your project*. You own it and can edit it; it's not a package you update. Shoogle searches across many registries at once. | "shadcn is copy-in, not install: components become our code, so we review and adapt them." |
| **Review before you paste** | We downloaded each registry file to a scratch folder and read it before it touched the repo. Pasted code runs in your users' browsers with your site's permissions. | "Third-party UI code gets the same review as any dependency." |
| **Server vs client components** | Next.js renders components on the server by default; they send HTML and no JavaScript. Anything that reacts to the mouse, scroll or timers needs `"use client"`. We kept sections as server components and made only the small animated pieces client ones. | "Push the client boundary down to the leaves." |
| **Scroll-driven animation** | Sections fade up as they enter the screen using pure CSS (`animation-timeline: view()`, the `.reveal` class). Browsers without it, or visitors with reduced motion, simply see the content, so it can never get stuck invisible. | "Progressive enhancement: the baseline works, the enhancement is optional." |
| **`prefers-reduced-motion`** | A setting the visitor's device reports. CSS reads it with `motion-reduce:` / `motion-safe:`; JavaScript with Motion's `useReducedMotion()`. | "We honour the OS reduced-motion preference (WCAG 2.3.3)." |
| **Design tokens** | Named colours like `brass-ink` defined once in `@theme`. Change the hex there and every section updates. | "A small token palette instead of hard-coded colours." |
| **Adapting third-party code** | We changed every block: removed libraries we don't use (`next-themes`, Radix icons), hid duplicate marquee copies from screen readers, made the number ticker announce only its final value, and swapped the purple defaults for our palette. | "Treat registry code as a starting point, not a black box." |

## 🔦 Syntax spotlight: the `"use client"` directive

**What it is.** A string on the very first line of a file that tells Next.js "this component runs in the browser, too".

```tsx
// src/components/magicui/number-ticker.tsx
"use client";

import { useInView, useMotionValue, useSpring } from "motion/react";
import { useEffect, useRef } from "react";

export function NumberTicker({ value, from = 0 }: { value: number; from?: number }) {
  const ref = useRef<HTMLSpanElement>(null);
  const isInView = useInView(ref, { once: true });
  // …counts from `from` to `value` once it is on screen
}
```

**How it works.** Without the directive, a component is a *server component*: Next.js runs it once on the server (here, at build time) and sends only HTML. Server components can't use `useState`, `useEffect`, event handlers like `onClick`, or browser things like `window`. With `"use client"`, Next.js also ships the component's JavaScript to the browser and *hydrates* it (attaches the interactivity to the HTML that's already there).

**Where the boundary sits.** `"use client"` marks a *boundary*: the file and everything it imports become client code. But a server component can still **render** a client component and pass it plain props. That's what `hero.tsx` does: it stays a server component and uses `<BlurFade>` and `<BorderBeam>`, which are client components. So only the tiny animated parts ship JavaScript.

**A gotcha we hit.** The footer (a server component) imported the `navItems` array from `site-header.tsx`, which became a client component when we added the scroll effect. From a server component, every export of a client file turns into a *reference* (a placeholder), not the real array, so `navItems.map` would break. The fix was to move `navItems` into its own plain file, `nav-items.ts`, that both can import.

**What happens without it.** Use `useState` in a file without `"use client"` and the build fails with "You're importing a component that needs useState…". Add it everywhere "just in case" and the page ships far more JavaScript than it needs.

**Close relatives:** `"use server"` (marks server actions, the opposite direction) and the `server-only` package (makes a file *refuse* to be imported by client code; we use it in `lib/server-api.ts`).

## How to check it yourself

1. `pnpm dev` in `frontend/`, open http://localhost:3000. **Predict first:** what happens to the header when you scroll down 30 pixels?
2. Hover the "everyday essentials" cards slowly: the border lights up under your pointer (Magic Card).
3. Click the three feature tabs, then press **Tab** to focus one and use the **↑/↓ arrow keys**. Base UI handles the keyboard for us.
4. Turn on reduced motion (macOS: System Settings → Accessibility → Display → Reduce motion; Windows: Settings → Accessibility → Visual effects → Animation effects off; or DevTools → Rendering → "Emulate CSS prefers-reduced-motion"). Reload. Nothing flickers, slides or counts, and all the text is still there.
5. Shrink the window to phone width. Nothing scrolls sideways, and below 360px "Start free" moves into the ☰ menu.
6. `pnpm build` still lists `○ /`: the page is static even with the animations.

## Your turn: add a block from Shoogle yourself

We'll do this together, one step at a time. The goal: put Magic UI's **Ripple** (soft rings spreading out) behind the panda in the final call to action.

**Step 1.** Go to [shoogle.dev](https://shoogle.dev), search for **ripple**, and open the Magic UI result. Find its **licence** (look in the footer or the GitHub repo) and tell me which licence it is and whether we may use it. That's all for step 1; once you've told me, we'll download it with the shadcn CLI and read the code together before it goes anywhere near `final-cta.tsx`.

Before a public launch, the placeholders from lesson 31 still apply: real prices in `pricing.tsx`, a source for the "fifth of the workday" figure in `problem.tsx`, and every claim in `security.tsx` true in production.
