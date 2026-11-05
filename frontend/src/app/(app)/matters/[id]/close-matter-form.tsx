"use client";

import { TriangleAlert } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { Field, FormError } from "@/components/form";
import { Spinner } from "@/components/loading/spinner";
import { Button } from "@/components/ui/button";
import { get, send } from "@/lib/client-api";
import { formatMoney } from "@/lib/time";
import type { MatterCloseCheck } from "@/lib/types";

/** "2 upcoming deadlines" / "1 open task". */
function count(n: number, one: string, many = `${one}s`): string {
  return `${n} ${n === 1 ? one : many}`;
}

/** What's still open, as sentences; empty when nothing is. */
function leftOpen(check: MatterCloseCheck): string[] {
  const lines: string[] = [];
  if (check.upcoming_deadlines) {
    const they = check.upcoming_deadlines === 1 ? "It leaves" : "They leave";
    lines.push(`${count(check.upcoming_deadlines, "deadline")} still ahead. ${they} the dashboard and reminders stop.`);
  }
  if (check.upcoming_events) lines.push(`${count(check.upcoming_events, "hearing or meeting", "hearings or meetings")} still scheduled.`);
  if (check.open_tasks) lines.push(`${count(check.open_tasks, "open task")}.`);
  if (check.running_timers) lines.push(`${count(check.running_timers, "timer")} still running on this matter.`);
  if (check.unbilled_minutes) {
    const hours = `${Math.floor(check.unbilled_minutes / 60)}.${Math.floor((check.unbilled_minutes % 60) / 6)}`;
    lines.push(`${hours} h of billable time not on an invoice yet.`);
  }
  if (check.unbilled_cents) lines.push(`${formatMoney(check.unbilled_cents)} unbilled in total (time and expenses).`);
  if (check.draft_invoices) lines.push(`${count(check.draft_invoices, "draft invoice")} not issued yet.`);
  return lines;
}

export function CloseMatterForm({ matterId }: { matterId: number }) {
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const [check, setCheck] = useState<MatterCloseCheck | null>(null);
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  async function start() {
    setOpen(true);
    setCheck(null);
    const result = await get<{ data: MatterCloseCheck }>(`/api/matters/${matterId}/close-check`);
    // If the check can't load, closing still works; the warning just isn't shown.
    if (result.ok) setCheck(result.data.data);
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const { closing_reason, closed_on } = Object.fromEntries(new FormData(event.currentTarget)) as Record<string, string>;
    setPending(true);
    setMessage(null);
    setErrors({});

    const result = await send("POST", `/api/matters/${matterId}/close`, { closing_reason, closed_on: closed_on || null });
    setPending(false);

    if (!result.ok) {
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      return;
    }
    router.refresh();
  }

  if (!open) {
    return (
      <Button variant="outline" className="h-9" onClick={() => void start()}>
        Close matter
      </Button>
    );
  }

  const warnings = check ? leftOpen(check) : [];

  return (
    <form method="post" onSubmit={submit} className="space-y-3">
      <FormError message={message} />
      {check === null ? (
        <p className="flex items-center gap-2 text-muted-foreground">
          <Spinner /> Checking what’s still open…
        </p>
      ) : warnings.length > 0 ? (
        <div role="alert" className="space-y-2 rounded-lg border border-amber-500/40 bg-amber-500/10 p-3">
          <p className="flex items-center gap-2 font-medium">
            <TriangleAlert className="size-4 text-amber-700 dark:text-amber-400" aria-hidden /> Still open on this matter
          </p>
          <ul className="list-disc space-y-1 pl-5">
            {warnings.map((line) => (
              <li key={line}>{line}</li>
            ))}
          </ul>
          <p className="text-xs text-muted-foreground">You can still close it, and reopen it later if the case comes back.</p>
        </div>
      ) : (
        <p className="text-muted-foreground">Nothing left open: no upcoming deadlines, tasks, hearings or unbilled time.</p>
      )}
      <div className="grid gap-3">
        <Field label="Reason" name="closing_reason" placeholder="e.g. Plan signed, Petition dismissed" required autoFocus error={errors.closing_reason} />
        <Field label="Closed on (optional, defaults to today)" name="closed_on" type="date" error={errors.closed_on} />
      </div>
      <div className="flex gap-2">
        <Button type="submit" disabled={pending} className="h-9">
          {pending && <Spinner />}
          {pending ? "Closing…" : "Close matter"}
        </Button>
        <Button type="button" variant="ghost" className="h-9" onClick={() => setOpen(false)}>
          Cancel
        </Button>
      </div>
    </form>
  );
}
