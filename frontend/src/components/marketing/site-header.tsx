"use client";

import { Menu } from "lucide-react";
import Link from "next/link";
import { useEffect, useState } from "react";
import { cn } from "@/lib/utils";
import { navItems } from "./nav-items";
import { CtaLink, Logo } from "./section";

/**
 * A floating navbar, a common pattern in the shadcn block libraries on
 * shoogle.dev: full width at the top of the page, then it shrinks into a
 * rounded "pill" once you scroll. The only JavaScript is the scroll check.
 */
export function SiteHeader() {
  const [scrolled, setScrolled] = useState(false);

  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 24);
    onScroll();
    window.addEventListener("scroll", onScroll, { passive: true });
    return () => window.removeEventListener("scroll", onScroll);
  }, []);

  return (
    // Fixed, so it floats over the hero instead of pushing it down.
    <header className="fixed inset-x-0 top-0 z-40 px-3 pt-3">
      <div
        className={cn(
          "mx-auto flex h-14 items-center justify-between gap-2 rounded-full border px-3 transition-all duration-300 sm:pl-5",
          scrolled
            ? "max-w-5xl border-navy/10 bg-white/80 shadow-[0_8px_32px_-12px_rgb(15_30_54/0.25)] backdrop-blur-md"
            : "max-w-6xl border-transparent bg-transparent",
        )}
      >
        <Link href="/" aria-label="Alison Burgess home" className="rounded-full outline-none focus-visible:ring-3 focus-visible:ring-brass/50">
          <Logo />
        </Link>

        <nav aria-label="Main" className="hidden lg:block">
          <ul className="flex items-center gap-1 text-sm text-muted-foreground">
            {navItems.map((item) => (
              <li key={item.href}>
                <a href={item.href} className="rounded-full px-3 py-2 transition-colors hover:bg-navy/5 hover:text-foreground">
                  {item.label}
                </a>
              </li>
            ))}
          </ul>
        </nav>

        <div className="flex items-center gap-1">
          <Link
            href="/login"
            className="hidden rounded-full px-4 py-2 text-sm font-medium transition-colors hover:bg-navy/5 sm:inline-flex"
          >
            Log in
          </Link>
          {/* Below 360px there's no room beside the logo, so the button moves into the menu. */}
          <span className="hidden min-[360px]:block">
            <CtaLink href="/register">Start free</CtaLink>
          </span>

          {/* A <details> menu opens and closes with no extra JavaScript. */}
          <details className="group relative lg:hidden">
            <summary
              aria-label="Menu"
              className="flex size-11 cursor-pointer list-none items-center justify-center rounded-full hover:bg-navy/5 [&::-webkit-details-marker]:hidden"
            >
              <Menu className="size-5" aria-hidden />
            </summary>
            <nav aria-label="Mobile" className="absolute right-0 mt-3 w-60 rounded-2xl border bg-white p-2 shadow-xl">
              <ul className="grid text-sm">
                {navItems.map((item) => (
                  <li key={item.href}>
                    <a href={item.href} className="block rounded-xl px-3 py-2.5 hover:bg-paper">
                      {item.label}
                    </a>
                  </li>
                ))}
                <li className="mt-1 border-t pt-1 sm:hidden">
                  <Link href="/login" className="block rounded-xl px-3 py-2.5 hover:bg-paper">
                    Log in
                  </Link>
                </li>
                <li className="min-[360px]:hidden">
                  <Link href="/register" className="block rounded-xl px-3 py-2.5 font-medium text-navy hover:bg-paper">
                    Start free
                  </Link>
                </li>
              </ul>
            </nav>
          </details>
        </div>
      </div>
    </header>
  );
}
