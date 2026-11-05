"use client";

import { Pencil, Trash2 } from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { confirmDialog } from "@/components/confirm-dialog";
import { Spinner } from "@/components/loading/spinner";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { send } from "@/lib/client-api";
import { formatDate, shortDate } from "@/lib/dates";
import { formatMoney } from "@/lib/time";
import type { PayerType, TimeEntry } from "@/lib/types";
import { TimeEntryForm } from "./time-entry-form";

type Props = {
  entries: TimeEntry[];
  today: string;
  canSeeBilling: boolean;
  /** "matter": rows show who worked; "person": rows show which matter. */
  show: "matter" | "person";
  /** Each matter's payer type, so the edit form knows whether time can be billed. */
  payerFor: (entry: TimeEntry) => PayerType;
  onChanged: (entry: TimeEntry) => void;
  onDeleted: (id: number) => void;
};

export function TimeEntryList({ entries, today, canSeeBilling, show, payerFor, onChanged, onDeleted }: Props) {
  if (entries.length === 0) return <p className="text-sm text-muted-foreground">No time logged yet.</p>;

  return (
    <ul className="divide-y text-sm">
      {entries.map((entry) => (
        <Row key={entry.id} entry={entry} today={today} canSeeBilling={canSeeBilling} show={show} payer={payerFor(entry)} onChanged={onChanged} onDeleted={onDeleted} />
      ))}
    </ul>
  );
}

function Row({ entry, today, canSeeBilling, show, payer, onChanged, onDeleted }: Omit<Props, "entries" | "payerFor"> & { entry: TimeEntry; payer: PayerType }) {
  const [editing, setEditing] = useState(false);
  const [deleting, setDeleting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function remove() {
    if (!(await confirmDialog({ title: "Delete this time entry?", description: entry.description, confirmLabel: "Delete entry", destructive: true }))) return;
    setDeleting(true);
    const result = await send("DELETE", `/api/time-entries/${entry.id}`);
    setDeleting(false);
    if (!result.ok) {
      setError(result.message);
      return;
    }
    onDeleted(entry.id);
  }

  if (editing && entry.matter_id) {
    return (
      <li className="py-3">
        <TimeEntryForm
          matter={{ id: entry.matter_id, reference: entry.matter?.reference ?? "", title: entry.matter?.title ?? "", payer_type: payer }}
          entry={entry}
          today={today}
          canSetRate={canSeeBilling}
          onSaved={(saved) => {
            setEditing(false);
            onChanged(saved);
          }}
          onCancel={() => setEditing(false)}
        />
      </li>
    );
  }

  return (
    <li className="flex items-start gap-3 py-2.5">
      <div className="w-12 shrink-0 text-right font-mono tabular-nums">{entry.hours}</div>
      <div className="min-w-0 flex-1">
        <p className="break-words">{entry.description}</p>
        <p className="text-xs text-muted-foreground">
          {formatDate(entry.worked_on, shortDate)}
          {show === "matter" && entry.user && <> · {entry.user.name}</>}
          {show === "person" && entry.matter && (
            <>
              {" · "}
              <Link href={`/matters/${entry.matter.id}`} className="hover:underline">
                {entry.matter.reference} {entry.matter.title}
              </Link>
            </>
          )}
          {canSeeBilling && entry.rate_cents !== undefined && entry.billable && <> · {formatMoney(entry.rate_cents)}/h</>}
        </p>
        {error && <p className="text-xs text-destructive">{error}</p>}
      </div>
      <div className="flex shrink-0 items-center gap-1">
        {!entry.billable && <Badge variant="secondary">Not billable</Badge>}
        {entry.billed &&
          (entry.invoice ? (
            <Link href={`/invoices/${entry.invoice.id}`} title="Billed time is locked until it's taken off the draft or the invoice is voided">
              <Badge variant="outline">{entry.invoice.status === "draft" ? "On draft invoice" : `Billed · ${entry.invoice.label}`}</Badge>
            </Link>
          ) : (
            <Badge variant="outline">Billed</Badge>
          ))}
        {canSeeBilling && entry.billable && entry.amount_cents !== undefined && <span className="tabular-nums">{formatMoney(entry.amount_cents)}</span>}
        {entry.can_edit && (
          <>
            <Button variant="ghost" size="icon-sm" aria-label={`Edit time entry: ${entry.description}`} onClick={() => setEditing(true)}>
              <Pencil />
            </Button>
            <Button variant="ghost" size="icon-sm" aria-label={`Delete time entry: ${entry.description}`} disabled={deleting} onClick={() => void remove()}>
              {deleting ? <Spinner /> : <Trash2 />}
            </Button>
          </>
        )}
      </div>
    </li>
  );
}
