"use client";

import { Play } from "lucide-react";
import { useState } from "react";
import { FormError } from "@/components/form";
import { Spinner } from "@/components/loading/spinner";
import { TimeEntryForm } from "@/components/time/time-entry-form";
import { TimeEntryList } from "@/components/time/time-entry-list";
import { Button } from "@/components/ui/button";
import { send } from "@/lib/client-api";
import { formatMoney, sumEntries } from "@/lib/time";
import { announceTimer, useRunningTimer } from "@/lib/timer";
import type { MatterTime, PayerType, RunningTimer, TimeEntry } from "@/lib/types";

type Props = {
  matter: { id: number; reference: string; title: string; payer_type: PayerType };
  initial: MatterTime;
  timer: RunningTimer | null;
  canSeeBilling: boolean;
};

/** Time on one matter: start the timer, log time by hand, and see who worked how long. */
export function TimePanel({ matter, initial, timer: initialTimer, canSeeBilling }: Props) {
  const [entries, setEntries] = useState(initial.data);
  const [adding, setAdding] = useState(false);
  const [starting, setStarting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const { timer } = useRunningTimer(initialTimer);
  const totals = sumEntries(entries);

  async function start() {
    setStarting(true);
    setError(null);
    const result = await send<{ data: RunningTimer }>("POST", "/api/timer", { matter_id: matter.id });
    setStarting(false);
    if (!result.ok) {
      setError(result.message);
      return;
    }
    announceTimer(result.data.data);
  }

  return (
    <div className="space-y-4 text-sm">
      <FormError message={error} />

      <div className="flex flex-wrap items-center justify-between gap-2">
        <p>
          <span className="font-medium">{totals.hours} h</span> logged
          {totals.billableHours !== totals.hours && <span className="text-muted-foreground"> · {totals.billableHours} h billable</span>}
          {canSeeBilling && totals.amountCents !== null && <span className="text-muted-foreground"> · {formatMoney(totals.amountCents)} unbilled</span>}
        </p>
        <div className="flex gap-2">
          {timer?.matter.id === matter.id ? (
            <span className="inline-flex h-9 items-center gap-2 text-muted-foreground">
              <span className="size-2 animate-pulse rounded-full bg-red-600" aria-hidden /> Timer running (top right)
            </span>
          ) : (
            <Button className="h-9" onClick={() => void start()} disabled={starting || timer !== null} title={timer ? `A timer is already running on ${timer.matter.reference}` : undefined}>
              {starting ? <Spinner /> : <Play />}
              Start timer
            </Button>
          )}
          {!adding && (
            <Button variant="outline" className="h-9" onClick={() => setAdding(true)}>
              Add time
            </Button>
          )}
        </div>
      </div>
      {timer && timer.matter.id !== matter.id && (
        <p className="text-xs text-muted-foreground">
          Your timer is running on {timer.matter.reference}. Stop it first to time this matter.
        </p>
      )}

      {adding && (
        <div className="rounded-lg border p-3">
          <TimeEntryForm
            matter={matter}
            today={initial.today}
            canSetRate={false}
            onSaved={(entry) => {
              setEntries((current) => sortEntries([entry, ...current]));
              setAdding(false);
            }}
            onCancel={() => setAdding(false)}
          />
        </div>
      )}

      <TimeEntryList
        entries={entries}
        today={initial.today}
        canSeeBilling={canSeeBilling}
        show="matter"
        payerFor={() => matter.payer_type}
        onChanged={(entry) => setEntries((current) => sortEntries(current.map((e) => (e.id === entry.id ? entry : e))))}
        onDeleted={(id) => setEntries((current) => current.filter((e) => e.id !== id))}
      />
    </div>
  );
}

/** Newest work first, like the API. */
function sortEntries(entries: TimeEntry[]): TimeEntry[] {
  return [...entries].sort((a, b) => b.worked_on.localeCompare(a.worked_on) || b.id - a.id);
}
