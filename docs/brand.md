# Alison Burgess — brand guide

The rules for using the logo, colors and type. Keep this file next to the code so every page, email and document uses the same assets.

## The mark: "Essential" panda

Only the black markings are drawn (ears, eye patches, nose); the white face is implied by the space around them. It is calm and flat on purpose: no smile, no gradients, no shading.

| File | Use it for |
|---|---|
| `frontend/public/brand/alison-burgess-mark.svg` | **Default.** Anywhere on screen: light *or* dark backgrounds (on dark, a white face appears behind the markings). |
| `frontend/public/brand/alison-burgess-mark-mono.svg` | One color only, eyes cut out as holes. Print, stamps, embossing, fax, or inline in the app where the color comes from CSS (`fill: currentColor`). Light backgrounds only. |
| `frontend/public/brand/alison-burgess-app-icon.svg` | The mark on a navy tile. Source for app and home-screen icons. |

Generated icons (do not edit by hand — change `frontend/scripts/build_brand.py` and re-run it):

| File | Where it shows up |
|---|---|
| `frontend/src/app/favicon.ico` (16, 32, 48 px) | Browser tabs, bookmarks, older browsers |
| `frontend/src/app/icon.svg` | Browser tabs in modern browsers (sharp at any size) |
| `frontend/src/app/apple-icon.png` (180 px) | iPhone/iPad "Add to Home Screen" |
| `frontend/public/icons/icon-192.png`, `icon-512.png` | Installed app (Android, desktop) via `src/app/manifest.ts` |
| `frontend/public/icons/icon-maskable-512.png` | Android adaptive icon; it may be cropped to a circle, so the panda sits in the middle 60% |

### Rules

- **Minimum size:** 16 px on screen, 6 mm in print.
- **Clear space:** keep empty space around the mark at least the width of one ear on every side.
- **Don't** add a smile, cheeks, outlines, shadows or gradients; don't stretch, rotate or recolor the markings (they are always ink black `#16181C`).
- **Don't** place the mono version on dark or busy backgrounds; use the default mark instead.

## Colors

| Name | Hex | Use |
|---|---|---|
| Ink | `#16181C` | The panda's markings; primary text |
| Paper | `#FFFFFF` | The panda's face; page background |
| Navy (brand) | `#22406E` | App icon tile, primary buttons, browser theme color. White text on navy is 10.3:1 (passes WCAG AA and AAA) |

## Type

- **Wordmark:** "Alison Burgess" set in **Newsreader** (Google Fonts), weight 600, tight letter-spacing (−0.01em). A serif reads as established and trustworthy to a legal audience.
- **Interface:** the app keeps its current sans-serif (Geist).
- The wordmark is not yet a finished SVG with outlined letters; until it is, set it as live text in Newsreader next to the mark.
