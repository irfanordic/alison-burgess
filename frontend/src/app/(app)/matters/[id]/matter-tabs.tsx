"use client";

import { Tabs } from "@base-ui/react/tabs";
import { usePathname, useSearchParams } from "next/navigation";
import { useRef } from "react";
import { type MatterTab, matterTabFrom } from "@/lib/matter-tabs";
import { cn } from "@/lib/utils";

export type MatterTabSpec = {
  value: MatterTab;
  label: string;
  /** A small number beside the label; hidden when 0. */
  count?: number;
  /** What the number means, for screen readers ("open", "to confirm"). */
  countLabel?: string;
  /** Amber instead of grey: something here needs a person. */
  alert?: boolean;
  panel: React.ReactNode;
};

/**
 * One section of the matter at a time instead of one long page. The open tab lives in the URL
 * (`?tab=tasks`), so a refresh, a shared link or a reminder lands on the same tab.
 */
export function MatterTabs({ tabs }: { tabs: MatterTabSpec[] }) {
  const searchParams = useSearchParams();
  const pathname = usePathname();
  const root = useRef<HTMLDivElement>(null);
  const current = matterTabFrom(searchParams.get("tab"));

  function select(value: MatterTab) {
    const params = new URLSearchParams(searchParams);
    if (value === "deadlines") params.delete("tab");
    else params.set("tab", value);
    const query = params.toString();
    // replaceState, not push: Back leaves the matter instead of stepping through every tab clicked.
    window.history.replaceState(null, "", query ? `${pathname}?${query}` : pathname);
    // If the tab bar is stuck to the top of a scrolled page, start the new tab from its beginning.
    if (root.current && root.current.getBoundingClientRect().top < 0) root.current.scrollIntoView({ block: "start" });
  }

  return (
    <Tabs.Root ref={root} value={current} onValueChange={(value) => select(value as MatterTab)} className="min-w-0">
      <Tabs.List
        aria-label="Sections of this matter"
        className="sticky top-0 z-10 -mx-1 mb-6 flex gap-4 overflow-x-auto overflow-y-hidden border-b bg-background/95 px-1 pt-2 text-sm whitespace-nowrap backdrop-blur"
      >
        {tabs.map((tab) => (
          <Tabs.Tab
            key={tab.value}
            value={tab.value}
            className="-mb-px inline-flex items-center gap-1.5 rounded-t-sm border-b-2 border-transparent pb-2 text-muted-foreground outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring data-active:border-foreground data-active:font-medium data-active:text-foreground"
          >
            {tab.label}
            {Boolean(tab.count) && (
              <>
                <span
                  aria-hidden
                  className={cn(
                    "rounded-full px-1.5 text-xs font-normal tabular-nums",
                    tab.alert ? "bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200" : "bg-muted text-muted-foreground",
                  )}
                >
                  {tab.count}
                </span>
                <span className="sr-only">
                  , {tab.count} {tab.countLabel}
                </span>
              </>
            )}
          </Tabs.Tab>
        ))}
      </Tabs.List>
      {tabs.map((tab) => (
        // keepMounted: hidden tabs stay alive, so a half-typed task or an open upload survives a tab switch.
        <Tabs.Panel key={tab.value} value={tab.value} keepMounted className="space-y-6 outline-none">
          {tab.panel}
        </Tabs.Panel>
      ))}
    </Tabs.Root>
  );
}
