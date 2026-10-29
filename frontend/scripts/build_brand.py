"""Generate the Alison Burgess brand files from one geometry definition.

Edit the shapes or colors below, then run from anywhere (needs ImageMagick 7):

    python3 frontend/scripts/build_brand.py

Outputs go to frontend/public/brand, frontend/public/icons and frontend/src/app.
Commit the regenerated files together with any change to this script.
"""
import pathlib
import subprocess
import tempfile

ROOT = pathlib.Path(__file__).resolve().parents[2]
PUBLIC = ROOT / "frontend/public"
APP = ROOT / "frontend/src/app"

INK = "#16181C"
WHITE = "#FFFFFF"
NAVY = "#22406E"

# Mark geometry on a 120-unit grid. The visible mark sits in the square 14..106.
VIEWBOX = "14 15 92 92"

EARS = '<circle cx="30" cy="31" r="13.5"/><circle cx="90" cy="31" r="13.5"/>'
PATCHES = (
    '<ellipse cx="43" cy="63" rx="11" ry="15.5" transform="rotate(30 43 63)"/>'
    '<ellipse cx="77" cy="63" rx="11" ry="15.5" transform="rotate(-30 77 63)"/>'
)
EYES = '<circle cx="46.5" cy="59" r="2.6"/><circle cx="73.5" cy="59" r="2.6"/>'
NOSE = '<path d="M52 80 Q60 77.5 68 80 Q65.5 87.5 60 88.5 Q54.5 87.5 52 80Z"/>'
FACE = '<ellipse cx="60" cy="67" rx="44" ry="39"/>'


def universal_body() -> str:
    """Full-color mark: white face + black markings. Works on light and dark backgrounds."""
    return (
        f'<g fill="{WHITE}">{FACE}</g>'
        f'<g fill="{INK}" stroke="{WHITE}" stroke-width="3">{EARS}</g>'
        f'<g fill="{INK}">{PATCHES}{NOSE}</g>'
        f'<g fill="{WHITE}">{EYES}</g>'
    )


def svg(body: str, viewbox: str = VIEWBOX, title: str = "Alison Burgess") -> str:
    return (
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="{viewbox}" role="img" aria-label="{title}">'
        f"<title>{title}</title>{body}</svg>\n"
    )


def mark_universal() -> str:
    return svg(universal_body())


def mark_mono() -> str:
    # One color only, with the eyes cut out as real holes, so it works for
    # print, stamps, embossing, or inline in the app (fill follows CSS `color`).
    return svg(
        '<mask id="ab-eyes" maskUnits="userSpaceOnUse" x="0" y="0" width="120" height="120">'
        f'<rect width="120" height="120" fill="#fff"/><g fill="#000">{EYES}</g></mask>'
        f'<g fill="currentColor" mask="url(#ab-eyes)">{EARS}{PATCHES}{NOSE}</g>'
    )


def app_icon(rounded: bool, scale: float) -> str:
    """Navy square with the mark centered. iOS and Android round the corners themselves,
    so their icons are full-bleed squares; the rounded version is for everywhere else."""
    rx = ' rx="27"' if rounded else ""
    return svg(
        f'<rect width="120" height="120"{rx} fill="{NAVY}"/>'
        f'<g transform="translate(60 61) scale({scale}) translate(-60 -60)">{universal_body()}</g>',
        viewbox="0 0 120 120",
    )


def write(path: pathlib.Path, text: str) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(text)
    print("wrote", path.relative_to(ROOT))


def render(svg_text: str, out: pathlib.Path, px: int) -> None:
    out.parent.mkdir(parents=True, exist_ok=True)
    with tempfile.NamedTemporaryFile("w", suffix=".svg", delete=False) as f:
        f.write(svg_text)
    subprocess.run(
        ["magick", "-background", "none", "-density", str(int(96 * px / 92 * 1.5)), f.name,
         "-resize", f"{px}x{px}", "-gravity", "center", "-extent", f"{px}x{px}",
         "-strip", f"PNG32:{out}"],
        check=True,
    )
    print("rendered", out.relative_to(ROOT) if out.is_relative_to(ROOT) else out, f"{px}px")


# --- Source SVGs (the "masters") ---
write(PUBLIC / "brand/alison-burgess-mark.svg", mark_universal())
write(PUBLIC / "brand/alison-burgess-mark-mono.svg", mark_mono())
write(PUBLIC / "brand/alison-burgess-app-icon.svg", app_icon(rounded=True, scale=0.72))

# --- Next.js file-convention icons (picked up automatically from src/app) ---
write(APP / "icon.svg", mark_universal())
render(app_icon(rounded=False, scale=0.68), APP / "apple-icon.png", 180)

with tempfile.TemporaryDirectory() as tmp:
    sizes = [16, 32, 48]
    pngs = []
    for px in sizes:
        p = pathlib.Path(tmp) / f"fav-{px}.png"
        render(mark_universal(), p, px)
        pngs.append(str(p))
    subprocess.run(["magick", *pngs, str(APP / "favicon.ico")], check=True)
    print("wrote", (APP / "favicon.ico").relative_to(ROOT), sizes)

# --- Web app manifest icons ---
render(app_icon(rounded=True, scale=0.72), PUBLIC / "icons/icon-192.png", 192)
render(app_icon(rounded=True, scale=0.72), PUBLIC / "icons/icon-512.png", 512)
# Maskable: Android may crop to a circle, so the mark stays inside the central safe zone.
render(app_icon(rounded=False, scale=0.58), PUBLIC / "icons/icon-maskable-512.png", 512)
