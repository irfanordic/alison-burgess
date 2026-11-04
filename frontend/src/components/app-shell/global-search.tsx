"use client";

import { Search } from "lucide-react";
import Form from "next/form";
import Link from "next/link";
import { useEffect, useRef } from "react";
import { buttonVariants } from "@/components/ui/button";
import { Input } from "@/components/ui/input";

/**
 * The search box in the top bar. A plain GET form to /search?q=…, so it works
 * without JavaScript; <Form> turns it into a client-side navigation when it can.
 * On phones the top bar is tight, so it's an icon that opens the search page.
 */
export function GlobalSearch() {
  const inputRef = useRef<HTMLInputElement>(null);

  // "/" jumps to search from anywhere, as on GitHub or Gmail, unless you're already typing.
  useEffect(() => {
    function onKeyDown(event: KeyboardEvent) {
      if (event.key !== "/" || event.metaKey || event.ctrlKey || event.altKey) return;
      const target = event.target as HTMLElement | null;
      if (target?.closest("input, textarea, select, [contenteditable='true']")) return;
      if (!inputRef.current?.offsetParent) return; // hidden (phone layout)
      event.preventDefault();
      inputRef.current.focus();
    }
    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  }, []);

  return (
    <>
      <Form action="/search" role="search" aria-label="Quick search" className="relative hidden w-full max-w-xs md:block">
        <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden />
        <Input
          ref={inputRef}
          name="q"
          type="search"
          minLength={2}
          maxLength={100}
          required
          placeholder="Search…"
          aria-label="Search contacts, matters, documents and tasks"
          aria-keyshortcuts="/"
          className="peer h-9 pr-8 pl-8"
        />
        <kbd className="pointer-events-none absolute peer-[:not(:placeholder-shown)]:hidden top-1/2 right-2 -translate-y-1/2 rounded border px-1.5 text-[10px] text-muted-foreground">/</kbd>
      </Form>
      <Link href="/search" aria-label="Search" className={buttonVariants({ variant: "ghost", className: "size-9 p-0 md:hidden" })}>
        <Search aria-hidden />
      </Link>
    </>
  );
}
