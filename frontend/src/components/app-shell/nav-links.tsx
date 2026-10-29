"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { cn } from "@/lib/utils";
import { NAVIGATION } from "@/lib/navigation";
import type { Ability } from "@/lib/types";

type Props = { abilities: Ability[]; onNavigate?: () => void };

export function NavLinks({ abilities, onNavigate }: Props) {
  const pathname = usePathname();

  return (
    <nav aria-label="Main" className="flex flex-col gap-6">
      {NAVIGATION.map((section, index) => {
        const items = section.items.filter((item) => !item.ability || abilities.includes(item.ability));
        if (!items.length) return null;

        return (
          <div key={section.title ?? index} className="flex flex-col gap-0.5">
            {section.title && <p className="px-2 pb-1 text-xs font-medium text-muted-foreground">{section.title}</p>}
            {items.map(({ href, label, icon: Icon, soon }) => {
              if (soon) {
                return (
                  <span
                    key={href}
                    aria-disabled="true"
                    className="flex items-center gap-2.5 rounded-md px-2 py-1.5 text-sm text-muted-foreground/70"
                  >
                    <Icon className="size-4" aria-hidden />
                    {label}
                    <span className="ml-auto rounded bg-muted px-1.5 py-0.5 text-[10px] uppercase tracking-wide">Soon</span>
                  </span>
                );
              }

              const active = pathname === href || pathname.startsWith(`${href}/`);
              return (
                <Link
                  key={href}
                  href={href}
                  onClick={onNavigate}
                  aria-current={active ? "page" : undefined}
                  className={cn(
                    "flex items-center gap-2.5 rounded-md px-2 py-1.5 text-sm transition-colors hover:bg-muted",
                    active && "bg-muted font-medium text-foreground",
                  )}
                >
                  <Icon className="size-4" aria-hidden />
                  {label}
                </Link>
              );
            })}
          </div>
        );
      })}
    </nav>
  );
}
