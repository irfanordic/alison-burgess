"use client";

import { useState } from "react";
import { StartTimerButton } from "@/components/time/start-timer-button";
import { TimeEntryForm } from "@/components/time/time-entry-form";
import { TimeEntryList } from "@/components/time/time-entry-list";
import { Button } from "@/components/ui/button";
import { formatMoney, sumEntries } from "@/lib/time";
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
  const totals = sumEntries(entries);

  return (
    <div className="space-y-4 text-sm">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p>
          <span className="font-medium">{totals.hours} h</span> logged
          {totals.billableHours !== totals.hours && <span className="text-muted-foreground"> · {totals.billableHours} h billable</span>}
          {canSeeBilling && totals.amountCents !== null && <span className="text-muted-foreground"> · {formatMoney(totals.amountCents)} unbilled</span>}
        </p>
        <div className="flex items-start gap-2">
          <StartTimerButton matter={matter} initialTimer={initialTimer} />
          {!adding && (
            <Button variant="outline" className="h-9" onClick={() => setAdding(true)}>
              Add time
            </Button>
          )}
        </div>
      </div>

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
