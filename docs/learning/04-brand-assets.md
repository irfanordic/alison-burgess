# Lesson 04 — Logo and app icons

We picked the **Essential** panda (round 2 of the logo exploration) and turned it into every file a modern web app needs. The rules for using it live in [`docs/brand.md`](../brand.md).

## What we built

| File | Why it exists |
|---|---|
| `public/brand/*.svg` | The **master** logo files. Everything else is made from these. |
| `src/app/favicon.ico`, `icon.svg`, `apple-icon.png` | Tab and home-screen icons. Next.js finds them **by file name** and adds the `<link>` tags to `<head>` for us. |
| `src/app/manifest.ts` | The **web app manifest**: name, colors and icons used when someone installs the app. |
| `public/icons/*.png` | Install icons the manifest points to. |
| `scripts/build_brand.py` | Generates all of the above from one definition of the shapes. |

## Concepts

| Concept | Plain-language version | Interview phrasing |
|---|---|---|
| **Vector vs raster** | SVG stores shapes ("a circle here"), so it is sharp at any size. PNG/ICO store pixels, so each size is drawn separately. | "SVG for the master and modern browsers; raster exports where a platform requires them." |
| **Favicon sizes** | A `.ico` file can hold several pictures. We pack 16, 32 and 48 px so each screen picks the sharpest one. | "Multi-resolution ICO as the legacy fallback, SVG icon for modern browsers." |
| **File conventions** | Next.js treats certain file names in `src/app` as special (`page.tsx`, `layout.tsx`, `icon.svg`, `manifest.ts`). No config needed. | "Convention over configuration." |
| **Platform icon rules** | iOS fills transparent pixels with black and rounds corners itself, so `apple-icon.png` is a solid, square tile. Android may crop to a circle, so the **maskable** icon keeps the panda in the middle "safe zone". | "Know each platform's icon masking rules." |
| **One-color first** | A logo gets photocopied, faxed and stamped. If it only works in color, it breaks there. Our mark is pure black and white; navy only appears *around* it. | "Design the mono version first; color is an enhancement." |
| **Generated files + their generator** | The script and its outputs are committed together. Anyone can regenerate the icons after a change, and nobody hand-edits a PNG that silently drifts from the logo. | "Single source of truth; reproducible builds." |
| **Contrast ratio** | How much text stands out from its background. WCAG AA asks for 4.5:1 for normal text; white on our navy is 10.3:1. | "We checked brand colors against WCAG before adopting them." |

## 🔦 Syntax spotlight: Next.js `metadata` and special files

**What it is.** How a Next.js app fills in the page's `<head>` (tab title, icons, app name) without writing HTML tags by hand.

```ts
// src/app/(app)/time/page.tsx: one page's tab title
export const metadata: Metadata = { title: "Time · Alison Burgess" };

// src/app/manifest.ts: becomes /manifest.webmanifest (installable app info)
export default function manifest(): MetadataRoute.Manifest {
  return { name: "Alison Burgess", icons: [/* … */] };
}
```

**How it works.** Next.js looks for a `const` named exactly `metadata` exported from a `layout.tsx` or `page.tsx`, and turns it into `<title>`, `<meta>` and `<link>` tags. A page's metadata overrides its layout's. Some **file names** are special too: put `icon.svg`, `apple-icon.png`, `favicon.ico` or `manifest.ts` in `src/app/` and Next adds the right tags automatically. That's how the panda icons from this lesson reach every page.

**Gotchas:**
- It only works in **server components**. A file that starts with `"use client"` can't export `metadata`.
- The name must be exactly `metadata` (or `generateMetadata`). A typo is silently ignored.

**Close relative:** `export async function generateMetadata({ params })` for titles that depend on data, e.g. a matter page titled "Estate of Thomas Okafor". We use a fixed title on matter pages for now. Putting client names in tab titles also puts them in browser history, which matters for confidentiality.

## How to check it yourself

1. `pnpm dev` in `frontend/`, open http://localhost:3000. **Predict first:** what icon will the tab show?
2. Switch your OS or browser to dark mode. The tab icon should show a white face (that's why the default mark carries one).
3. Open http://localhost:3000/manifest.webmanifest. You'll see the JSON that `manifest.ts` produced.
4. Chrome DevTools → **Application** → **Manifest** shows the icons and flags problems.

## Optional practice (once the app-shell PR is merged)

The sidebar currently starts with the firm's name only. Add the mark at the top of the sidebar, with the wordmark "Alison Burgess" in Newsreader beside it, above the firm name. Hints: `next/image` with `src="/brand/alison-burgess-mark.svg"`, and `next/font/google` to load Newsreader the same way `layout.tsx` loads Geist. Open a PR and I'll review it.
