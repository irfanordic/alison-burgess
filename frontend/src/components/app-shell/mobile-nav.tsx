"use client";

import { Menu } from "lucide-react";
import { useState } from "react";
import { Button } from "@/components/ui/button";
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetTrigger } from "@/components/ui/sheet";
import type { Ability } from "@/lib/types";
import { NavLinks } from "./nav-links";

/** Below the md breakpoint the sidebar is hidden; this slide-over replaces it. */
export function MobileNav({ firmName, abilities }: { firmName: string; abilities: Ability[] }) {
  const [open, setOpen] = useState(false);

  return (
    <Sheet open={open} onOpenChange={setOpen}>
      <SheetTrigger render={<Button variant="ghost" size="icon" className="md:hidden" aria-label="Open menu" />}>
        <Menu />
      </SheetTrigger>
      <SheetContent side="left" className="w-72 p-4">
        <SheetHeader className="p-0">
          <SheetTitle className="truncate text-left">{firmName}</SheetTitle>
        </SheetHeader>
        <NavLinks abilities={abilities} onNavigate={() => setOpen(false)} />
      </SheetContent>
    </Sheet>
  );
}
