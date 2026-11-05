"use client";

import { Bell } from "lucide-react";
import { useRouter } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { get, send } from "@/lib/client-api";
import { formatDate, shortDate } from "@/lib/dates";
import type { ReminderFeed } from "@/lib/types";
import { cn } from "@/lib/utils";

/** Checks for new reminders every few minutes while the app is open (the server makes them hourly). */
const REFRESH_MS = 5 * 60 * 1000;

/** `initial` is loaded on the server with the page, so the count is right from the first paint. */
export function ReminderBell({ initial }: { initial: ReminderFeed }) {
  const router = useRouter();
  const [feed, setFeed] = useState<ReminderFeed>(initial);

  const load = useCallback(async () => {
    const result = await get<ReminderFeed>("/api/reminders");
    if (result.ok) setFeed(result.data);
  }, []);

  useEffect(() => {
    const timer = setInterval(() => void load(), REFRESH_MS);
    return () => clearInterval(timer);
  }, [load]);

  async function open(id: number, matterId: number, kind: "deadline" | "task") {
    const result = await send<{ unread_count: number }>("POST", `/api/reminders/${id}/read`);
    if (result.ok) {
      setFeed((current) => ({
        unread_count: result.data.unread_count,
        data: current.data.map((r) => (r.id === id ? { ...r, read: true } : r)),
      }));
    }
    // Straight to the matter's Deadlines or Tasks card, not the top of a long page.
    router.push(`/matters/${matterId}#${kind === "task" ? "tasks" : "deadlines"}`);
  }

  async function readAll() {
    const result = await send("POST", "/api/reminders/read-all");
    if (result.ok) setFeed((current) => ({ unread_count: 0, data: current.data.map((r) => ({ ...r, read: true })) }));
  }

  const unread = feed.unread_count;
  const label = unread ? `Reminders, ${unread} unread` : "Reminders";

  return (
    <DropdownMenu onOpenChange={(isOpen) => isOpen && void load()}>
      <DropdownMenuTrigger render={<Button variant="ghost" className="relative size-9 p-0" aria-label={label} />}>
        <Bell className="size-4" aria-hidden />
        {unread > 0 && (
          <span className="absolute top-1 right-1 grid min-w-4 place-items-center rounded-full bg-destructive px-1 text-[10px] leading-4 font-semibold text-white" aria-hidden>
            {unread > 9 ? "9+" : unread}
          </span>
        )}
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="w-80 max-w-[calc(100vw-2rem)]">
        <DropdownMenuGroup>
          <DropdownMenuLabel className="flex items-center justify-between">
            <span className="text-sm font-medium text-foreground">Reminders</span>
            {unread > 0 && (
              <button type="button" onClick={() => void readAll()} className="text-xs font-normal text-muted-foreground underline-offset-4 hover:underline">
                Mark all read
              </button>
            )}
          </DropdownMenuLabel>
        </DropdownMenuGroup>
        <DropdownMenuSeparator />
        {feed.data.length === 0 ? (
          <p className="px-2 py-3 text-sm text-muted-foreground">No reminders yet.</p>
        ) : (
          feed.data.map((reminder) => (
            <DropdownMenuItem key={reminder.id} onClick={() => void open(reminder.id, reminder.matter.id, reminder.kind)} className="items-start gap-2 py-2">
              <span className={cn("mt-1.5 size-2 shrink-0 rounded-full", reminder.read ? "bg-transparent" : "bg-destructive")} aria-hidden />
              <span className="min-w-0 space-y-0.5">
                <span className={cn("block text-sm", !reminder.read && "font-medium")}>
                  {reminder.when}: {reminder.title}
                </span>
                <span className="block truncate text-xs text-muted-foreground">
                  {reminder.matter.reference} · {reminder.matter.title} · {formatDate(reminder.due_on, shortDate)}
                </span>
                {!reminder.read && <span className="sr-only">(unread)</span>}
              </span>
            </DropdownMenuItem>
          ))
        )}
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
