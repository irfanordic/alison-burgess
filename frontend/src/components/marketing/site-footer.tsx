import Image from "next/image";
import Link from "next/link";
import { Container } from "./section";
import { navItems } from "./nav-items";

/** Dark footer with an oversized wordmark along the bottom edge, a common shadcn block footer layout. */
export function SiteFooter() {
  return (
    <footer className="relative overflow-hidden bg-navy-deep text-white">
      <Container className="grid gap-12 pt-20 pb-12 md:grid-cols-[1.6fr_1fr_1fr]">
        <div className="space-y-5">
          <span className="flex items-center gap-2.5">
            <Image src="/brand/alison-burgess-mark.svg" alt="" width={28} height={28} />
            <span className="font-serif text-lg font-semibold tracking-[-0.01em]">Alison Burgess</span>
          </span>
          <p className="max-w-sm text-sm text-white/70">
            Practice management for solo lawyers in estate planning, probate, guardianship and mental-health defense.
          </p>
          <p className="inline-flex items-center gap-2 rounded-full border border-white/15 px-3 py-1 text-xs text-white/70">
            <span className="size-1.5 rounded-full bg-brass" aria-hidden />
            Made in Massachusetts
          </p>
        </div>

        <nav aria-label="Product">
          <h2 className="text-xs font-semibold tracking-[0.18em] text-brass-soft uppercase">Product</h2>
          <ul className="mt-5 space-y-3 text-sm text-white/70">
            {navItems.map((item) => (
              <li key={item.href}>
                <a href={item.href} className="transition-colors hover:text-white">
                  {item.label}
                </a>
              </li>
            ))}
          </ul>
        </nav>

        <nav aria-label="Account">
          <h2 className="text-xs font-semibold tracking-[0.18em] text-brass-soft uppercase">Account</h2>
          <ul className="mt-5 space-y-3 text-sm text-white/70">
            <li>
              <Link href="/login" className="transition-colors hover:text-white">
                Log in
              </Link>
            </li>
            <li>
              <Link href="/register" className="transition-colors hover:text-white">
                Create your firm account
              </Link>
            </li>
          </ul>
        </nav>
      </Container>

      <Container className="flex flex-col gap-2 border-t border-white/10 py-6 text-xs text-white/70 md:flex-row md:justify-between">
        <p>© 2026 Alison Burgess</p>
        <p>Software, not a law firm. Always verify computed deadlines against the governing statute or rule.</p>
      </Container>

      {/* Decorative: the wordmark, huge and faint, cropped by the bottom of the page. */}
      <p
        aria-hidden
        className="pointer-events-none -mb-[0.28em] text-center font-serif text-[14vw] leading-none font-semibold tracking-[-0.04em] whitespace-nowrap text-white/[0.04] select-none"
      >
        Alison Burgess
      </p>
    </footer>
  );
}
