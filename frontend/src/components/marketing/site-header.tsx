import { Popover } from "@base-ui/react/popover";
import Link from "next/link";
import { Logo } from "./section";

export const navItems = [
  { href: "#downloads", label: "Downloads" },
  { href: "#features", label: "Features" },
  { href: "#how-it-works", label: "How it works" },
  { href: "#practice-areas", label: "Practice areas" },
  { href: "#security", label: "Security" },
  { href: "#pricing", label: "Pricing" },
  { href: "#faq", label: "FAQ" },
];

const menuLinkClass = "block rounded-md px-3 py-2.5 hover:bg-neutral-100 focus-visible:outline-2 focus-visible:outline-navy";

export function SiteHeader() {
  return (
    <header className="bg-white">
      <div className="mx-auto flex w-full max-w-7xl items-center justify-between gap-4 px-4 py-6 sm:px-6 lg:px-8">
        <Link href="/" aria-label="Alison Burgess home">
          <Logo />
        </Link>

        <div className="flex shrink-0 items-center gap-2.5">
          <Popover.Root>
            <Popover.Trigger
              aria-label="Menu"
              className="grid size-10 cursor-pointer place-items-center rounded-full border border-black/15 text-neutral-900 transition-colors hover:bg-neutral-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy"
            >
              <span aria-hidden className="grid gap-1">
                <span className="h-px w-[18px] rounded-full bg-current" />
                <span className="h-px w-[18px] rounded-full bg-current" />
              </span>
            </Popover.Trigger>
            <Popover.Portal>
              <Popover.Positioner align="end" sideOffset={8} className="z-50">
                <Popover.Popup
                  aria-label="Site menu"
                  className="max-h-(--available-height) w-56 max-w-(--available-width) overflow-y-auto rounded-2xl border border-neutral-200 bg-white p-2 text-sm text-neutral-900 shadow-lg outline-none"
                >
                  <nav aria-label="Main">
                    <ul>
                      {navItems.map(({ href, label }) => (
                        <li key={href}>
                          <Popover.Close nativeButton={false} render={<a href={href} role="link" />} className={menuLinkClass}>
                            {label}
                          </Popover.Close>
                        </li>
                      ))}
                      <li className="mt-1 border-t border-neutral-200 pt-1">
                        <Popover.Close nativeButton={false} render={<Link href="/login" role="link" />} className={menuLinkClass}>
                          Log in
                        </Popover.Close>
                      </li>
                      <li className="md:hidden">
                        <Popover.Close nativeButton={false} render={<Link href="/register" role="link" />} className={menuLinkClass}>
                          Start on the web
                        </Popover.Close>
                      </li>
                    </ul>
                  </nav>
                </Popover.Popup>
              </Popover.Positioner>
            </Popover.Portal>
          </Popover.Root>
          <Link
            href="/register"
            className="hidden h-11 items-center rounded-full bg-black px-5 font-(family-name:--font-hanken-grotesk) text-sm font-semibold text-white transition-colors hover:bg-neutral-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy md:inline-flex"
          >
            Start on the web
          </Link>
        </div>
      </div>
    </header>
  );
}
