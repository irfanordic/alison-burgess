"use client";

import { Square, Trash2 } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useRef, useState, type FormEvent } from "react";
import { FormError } from "@/components/form";
import { Spinner } from "@/components/loading/spinner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { send } from "@/lib/client-api";
import { formatElapsed } from "@/lib/time";
import { announceTimer, useElapsedSeconds, useRunningTimer } from "@/lib/timer";
import type { RunningTimer, TimeEntry } from "@/lib/types";

/**
 * The running timer in the top bar, on every page. Hidden when no timer runs.
 * Stopping asks for a description (it goes on the bill) and logs the time.
 */
export function TimerWidget({ initial }: { initial: RunningTimer | null }) {
  const router = useRouter();
  const { timer, startedAt } = useRunningTimer(initial);
  const elapsed = useElapsedSeconds(startedAt, timer !== null);
  const [open, setOpen] = useState(false);
  const [pending, setPending] = useState<"stop" | "discard" | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const panel = useRef<HTMLDivElement>(null);

  // Close on Escape or a click outside the panel.
  useEffect(() => {
    if (!open) return;
    const onKey = (event: KeyboardEvent) => event.key === "Escape" && setOpen(false);
    const onClick = (event: MouseEvent) => !panel.current?.contains(event.target as Node) && setOpen(false);
    document.addEventListener("keydown", onKey);
    document.addEventListener("mousedown", onClick);
    return () => {
      document.removeEventListener("keydown", onKey);
      document.removeEventListener("mousedown", onClick);
    };
  }, [open]);

  if (!timer) return null;

  async function stop(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const description = String(new FormData(event.currentTarget).get("description") ?? "");
    setPending("stop");
    setMessage(null);
    const result = await send<{ data: TimeEntry }>("POST", "/api/timer/stop", { description });
    setPending(null);
    if (!result.ok) {
      setMessage(result.errors.description?.[0] ?? result.message);
      // 409: already stopped elsewhere. Forget it here too.
      if (result.status === 409) announceTimer(null);
      return;
    }
    setOpen(false);
    announceTimer(null);
    router.refresh(); // the matter's time list and totals now include the new entry
  }

  async function discard() {
    if (!window.confirm("Discard this timer? The time won’t be logged.")) return;
    setPending("discard");
    const result = await send("DELETE", "/api/timer");
    setPending(null);
    if (!result.ok) {
      setMessage(result.message);
      return;
    }
    setOpen(false);
    announceTimer(null);
  }

  return (
    <div ref={panel} className="relative">
      <Button
        variant="outline"
        className="h-9 gap-2 px-2.5 font-mono tabular-nums"
        aria-expanded={open}
        aria-label={`Timer running on ${timer.matter.reference}: ${formatElapsed(elapsed)}. Open to stop.`}
        onClick={() => setOpen((current) => !current)}
      >
        <span className="size-2 animate-pulse rounded-full bg-red-600" aria-hidden />
        {formatElapsed(elapsed)}
        <span className="hidden font-sans text-xs text-muted-foreground sm:inline">{timer.matter.reference}</span>
      </Button>

      {open && (
        <div className="absolute right-0 top-full z-50 mt-2 w-[min(22rem,calc(100vw-2rem))] space-y-3 rounded-lg border bg-popover p-4 text-sm shadow-lg">
          <div>
            <p className="text-xs text-muted-foreground">Timing work on</p>
            <Link href={`/matters/${timer.matter.id}`} className="font-medium hover:underline" onClick={() => setOpen(false)}>
              {timer.matter.reference} · {timer.matter.title}
            </Link>
          </div>
          <form method="post" onSubmit={stop} className="space-y-3">
            <FormError message={message} />
            <div className="grid gap-1.5">
              <Label htmlFor="timer-description">What did you work on?</Label>
              <Input id="timer-description" name="description" defaultValue={timer.description ?? ""} placeholder="Shown on the client’s bill" className="h-9" autoFocus maxLength={1000} />
            </div>
            <div className="flex flex-wrap gap-2">
              <Button type="submit" disabled={pending !== null} className="h-9">
                {pending === "stop" ? <Spinner /> : <Square />}
                Stop &amp; log time
              </Button>
              <Button type="button" variant="ghost" disabled={pending !== null} className="h-9" onClick={() => void discard()}>
                {pending === "discard" ? <Spinner /> : <Trash2 />}
                Discard
              </Button>
            </div>
          </form>
          <p className="text-xs text-muted-foreground">Logged in 6-minute steps, using your firm’s rounding rule.</p>
        </div>
      )}
    </div>
  );
}
