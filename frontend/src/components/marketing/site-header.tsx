import { Menu } from "lucide-react";
import Link from "next/link";
import { Container, CtaLink, Logo } from "./section";

export const navItems = [
  { href: "#features", label: "Features" },
  { href: "#how-it-works", label: "How it works" },
  { href: "#practice-areas", label: "Practice areas" },
  { href: "#security", label: "Security" },
  { href: "#pricing", label: "Pricing" },
  { href: "#faq", label: "FAQ" },
];

export function SiteHeader() {
  return (
    <header className="sticky top-0 z-40 border-b bg-background">
      <Container className="flex h-16 items-center justify-between gap-2 sm:gap-6">
        <Link href="/" aria-label="Alison Burgess home">
          <Logo />
        </Link>

        <nav aria-label="Main" className="hidden lg:block">
          <ul className="flex items-center gap-7 text-sm text-muted-foreground">
            {navItems.map((item) => (
              <li key={item.href}>
                <a href={item.href} className="transition-colors hover:text-foreground">
                  {item.label}
                </a>
              </li>
            ))}
          </ul>
        </nav>

        <div className="flex items-center gap-2">
          <Link
            href="/login"
            className="hidden rounded-lg px-3 py-2 text-sm font-medium hover:bg-muted sm:inline-flex"
          >
            Log in
          </Link>
          <div className="hidden min-[380px]:block"><CtaLink href="/register">Start free</CtaLink></div>

          {/* A <details> menu opens and closes with no JavaScript, so the page stays fully static. */}
          <details className="group relative lg:hidden">
            <summary
              aria-label="Menu"
              className="flex size-11 cursor-pointer list-none items-center justify-center rounded-lg hover:bg-muted [&::-webkit-details-marker]:hidden"
            >
              <Menu className="size-5" aria-hidden />
            </summary>
            <nav
              aria-label="Mobile"
              className="absolute right-0 mt-2 w-56 rounded-xl border bg-background p-2 shadow-lg"
            >
              <ul className="grid text-sm">
                {navItems.map((item) => (
                  <li key={item.href}>
                    <a href={item.href} className="block rounded-md px-3 py-2.5 hover:bg-muted">
                      {item.label}
                    </a>
                  </li>
                ))}
                <li className="mt-1 border-t pt-1 sm:hidden">
                  <Link href="/login" className="block rounded-md px-3 py-2.5 hover:bg-muted">
                    Log in
                  </Link>
                </li>
                <li className="min-[380px]:hidden">
                  <Link href="/register" className="block rounded-md px-3 py-2.5 hover:bg-muted">Start free</Link>
                </li>
              </ul>
            </nav>
          </details>
        </div>
      </Container>
    </header>
  );
}
