"use client";

import { Plus, Trash2 } from "lucide-react";
import { useState, type FormEvent } from "react";
import { confirmDialog } from "@/components/confirm-dialog";
import { Field, FormError } from "@/components/form";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { send } from "@/lib/client-api";
import { countdown, formatDate, shortDate } from "@/lib/dates";
import { deadlineStatusBadge as statusBadge } from "@/lib/deadlines";
import type { Deadline, KeyDate, MatterDeadlines } from "@/lib/types";
import { selectClass } from "@/lib/matters";
import { cn } from "@/lib/utils";
import { Spinner } from "@/components/loading/spinner";

type Props = {
  matterId: number;
  initial: MatterDeadlines;
  editable: boolean;
  canConfirm: boolean;
};

export function DeadlinesPanel({ matterId, initial, editable, canConfirm }: Props) {
  const [data, setData] = useState(initial);

  function replaceDeadline(updated: Deadline) {
    setData((current) => ({ ...current, deadlines: current.deadlines.map((d) => (d.id === updated.id ? updated : d)) }));
  }

  function addDeadline(added: Deadline) {
    // Same order as the API: soonest first.
    setData((current) => ({ ...current, deadlines: [...current.deadlines, added].sort((a, b) => (a.due_on ?? "").localeCompare(b.due_on ?? "")) }));
  }

  function removeDeadline(id: number) {
    setData((current) => ({ ...current, deadlines: current.deadlines.filter((d) => d.id !== id) }));
  }

  return (
    <div className="space-y-6 text-sm">
      {data.key_dates.length > 0 && (
        <section className="space-y-3" aria-labelledby="key-dates-heading">
          <h3 id="key-dates-heading" className="text-xs font-medium text-muted-foreground">
            Key dates — deadlines are counted from these
          </h3>
          <div className="grid gap-3 sm:grid-cols-2">
            {data.key_dates.map((keyDate) => (
              <KeyDateForm key={keyDate.key} matterId={matterId} keyDate={keyDate} editable={editable} onSaved={setData} />
            ))}
          </div>
        </section>
      )}

      {data.deadlines.length === 0 ? (
        <p className="text-muted-foreground">
          No deadlines yet. They appear when the matter reaches a stage with rules or a key date is entered, or add one by hand below.
        </p>
      ) : (
        <ul className="divide-y rounded-lg border">
          {data.deadlines.map((deadline) => (
            <DeadlineItem
              key={deadline.id}
              deadline={deadline}
              canConfirm={canConfirm && editable}
              editable={editable}
              onChange={replaceDeadline}
              onRemoved={removeDeadline}
            />
          ))}
        </ul>
      )}

      {editable && <AddDeadlineForm matterId={matterId} onAdded={addDeadline} />}
    </div>
  );
}

function KeyDateForm({ matterId, keyDate, editable, onSaved }: { matterId: number; keyDate: KeyDate; editable: boolean; onSaved: (data: MatterDeadlines) => void }) {
  const [value, setValue] = useState(keyDate.date ?? "");
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string[] | undefined>();
  const changed = value !== (keyDate.date ?? "");

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setPending(true);
    setError(undefined);
    const result = await send<MatterDeadlines>("PUT", `/api/matters/${matterId}/key-dates/${keyDate.key}`, { date: value });
    setPending(false);
    if (!result.ok) {
      setError(result.errors.date ?? [result.message]);
      return;
    }
    onSaved(result.data);
  }

  return (
    <form method="post" onSubmit={save} className="flex items-end gap-2">
      <div className="flex-1">
        <Field
          label={keyDate.label}
          name={`key-date-${keyDate.key}`}
          type="date"
          value={value}
          onChange={(event) => setValue(event.target.value)}
          disabled={!editable || pending}
          required
          error={error}
        />
      </div>
      {editable && changed && value && (
        <Button type="submit" disabled={pending} className="h-9">
          {pending && <Spinner />}
          {pending ? "Saving…" : "Save"}
        </Button>
      )}
    </form>
  );
}

type ItemProps = { deadline: Deadline; canConfirm: boolean; editable: boolean; onChange: (deadline: Deadline) => void; onRemoved: (id: number) => void };

function DeadlineItem({ deadline, canConfirm, editable, onChange, onRemoved }: ItemProps) {
  const [removing, setRemoving] = useState(false);
  const [removeError, setRemoveError] = useState<string | null>(null);
  const badge = statusBadge[deadline.status];
  const due = deadline.days_until !== null ? countdown(deadline.days_until) : null;
  const needsAction = deadline.status === "unconfirmed" || deadline.status === "needs_review";

  async function remove() {
    if (!(await confirmDialog({ title: `Remove “${deadline.title}”?`, description: "Only do this if it was added by mistake.", confirmLabel: "Remove deadline", destructive: true }))) return;
    setRemoving(true);
    setRemoveError(null);
    const result = await send("DELETE", `/api/deadlines/${deadline.id}`);
    setRemoving(false);
    if (!result.ok) {
      setRemoveError(result.message);
      return;
    }
    onRemoved(deadline.id);
  }

  return (
    <li className="space-y-2 p-3">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="space-y-1">
          <p className="font-medium">{deadline.title}</p>
          <div className="flex flex-wrap gap-1.5">
            <Badge variant={badge.variant}>{badge.label}</Badge>
            {deadline.owner === "other_party" && <Badge variant="outline">Other party’s deadline</Badge>}
            {deadline.manual && <Badge variant="secondary">Entered by hand</Badge>}
            {deadline.rule_verified === false && (
              <Badge variant="outline" className="border-amber-500/50 text-amber-800 dark:text-amber-300" title="This rule hasn’t been checked against the statute yet.">
                Rule not yet verified
              </Badge>
            )}
          </div>
        </div>
        {deadline.due_on && due && (
          <p className="text-right">
            <span className="block font-medium">{formatDate(deadline.due_on)}</span>
            <span className={cn("text-xs font-medium", due.tone)}>{due.text}</span>
          </p>
        )}
      </div>

      {deadline.error ? (
        <p className="text-destructive">{deadline.error}</p>
      ) : deadline.status === "needs_date" ? (
        <p className="text-muted-foreground">Enter “{deadline.trigger_label}” above to calculate it.</p>
      ) : null}

      {deadline.status === "needs_review" && deadline.computed_on && (
        <p className="rounded-md bg-destructive/10 p-2 text-destructive">
          {deadline.trigger_label} changed. The rule now gives <strong>{formatDate(deadline.computed_on)}</strong>; you confirmed{" "}
          {deadline.due_on && formatDate(deadline.due_on)}.
        </p>
      )}

      {deadline.adjusted && deadline.status === "confirmed" && deadline.computed_on && (
        <p className="text-muted-foreground">
          Adjusted from {formatDate(deadline.computed_on)}: “{deadline.adjustment_note}”
        </p>
      )}

      {deadline.rule_summary && (
        <details className="group">
          <summary className="cursor-pointer text-xs text-muted-foreground hover:text-foreground">How this was calculated</summary>
          <div className="mt-2 space-y-1.5 rounded-md bg-muted/50 p-2 text-xs">
            <p>
              <strong>Rule:</strong> {deadline.rule_summary}
              {deadline.trigger_date && <> ({formatDate(deadline.trigger_date)})</>}. The starting day doesn’t count.
            </p>
            {deadline.skipped.length > 0 && (
              <p>
                <strong>Skipped:</strong> {deadline.skipped.map((day) => `${formatDate(day.date, shortDate)} (${day.reason})`).join(", ")}
              </p>
            )}
            {deadline.source_citation && (
              <p>
                <strong>Source:</strong> {deadline.source_citation}
              </p>
            )}
            {deadline.confirmed_at && (
              <p>
                <strong>Confirmed</strong>
                {deadline.confirmed_by ? ` by ${deadline.confirmed_by}` : ""}
              </p>
            )}
          </div>
        </details>
      )}

      {deadline.manual && deadline.source_citation && <p className="text-xs text-muted-foreground">Source: {deadline.source_citation}</p>}

      {canConfirm && needsAction && deadline.computed_on && <ConfirmControls deadline={deadline} onConfirmed={onChange} />}

      {deadline.manual && editable && (
        <div className="space-y-1">
          {removeError && <p className="text-xs text-destructive">{removeError}</p>}
          <Button variant="ghost" className="h-8 px-2 text-muted-foreground" disabled={removing} onClick={() => void remove()}>
            {removing ? <Spinner /> : <Trash2 />}
            Remove
          </Button>
        </div>
      )}
    </li>
  );
}

function ConfirmControls({ deadline, onConfirmed }: { deadline: Deadline; onConfirmed: (deadline: Deadline) => void }) {
  const [adjusting, setAdjusting] = useState(false);
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  async function confirm(body: Record<string, unknown> = {}) {
    setPending(true);
    setMessage(null);
    setErrors({});
    const result = await send<{ data: Deadline }>("POST", `/api/deadlines/${deadline.id}/confirm`, body);
    setPending(false);
    if (!result.ok) {
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      return;
    }
    onConfirmed(result.data.data);
  }

  function submitAdjusted(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const { due_on, adjustment_note } = Object.fromEntries(new FormData(event.currentTarget)) as Record<string, string>;
    void confirm({ due_on, adjustment_note });
  }

  if (adjusting) {
    return (
      <form method="post" onSubmit={submitAdjusted} className="space-y-3 rounded-md border p-3">
        <FormError message={message} />
        <div className="grid gap-3 sm:grid-cols-[11rem_1fr]">
          <Field label="Date" name="due_on" type="date" defaultValue={deadline.computed_on ?? ""} required error={errors.due_on} />
          <Field label="Why it differs" name="adjustment_note" placeholder="e.g. Court set the hearing for this day" required error={errors.adjustment_note} />
        </div>
        <div className="flex gap-2">
          <Button type="submit" disabled={pending} className="h-9">
            {pending && <Spinner />}
            {pending ? "Saving…" : "Confirm this date"}
          </Button>
          <Button type="button" variant="ghost" className="h-9" onClick={() => setAdjusting(false)}>
            Cancel
          </Button>
        </div>
      </form>
    );
  }

  return (
    <div className="space-y-2">
      <FormError message={message} />
      <div className="flex flex-wrap gap-2">
        <Button className="h-8" disabled={pending} onClick={() => void confirm()}>
          {pending && <Spinner />}
          {pending ? "Confirming…" : deadline.status === "needs_review" ? `Accept ${formatDate(deadline.computed_on!, shortDate)}` : "Confirm"}
        </Button>
        <Button variant="outline" className="h-8" disabled={pending} onClick={() => setAdjusting(true)}>
          Adjust date…
        </Button>
      </div>
    </div>
  );
}

/** A date no rule produces, e.g. one the court ordered. */
function AddDeadlineForm({ matterId, onAdded }: { matterId: number; onAdded: (deadline: Deadline) => void }) {
  const [open, setOpen] = useState(false);
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const values = Object.fromEntries(new FormData(form)) as Record<string, string>;
    setPending(true);
    setMessage(null);
    setErrors({});
    const result = await send<{ data: Deadline }>("POST", `/api/matters/${matterId}/deadlines`, { ...values, source_citation: values.source_citation || null });
    setPending(false);
    if (!result.ok) {
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      return;
    }
    form.reset();
    setOpen(false);
    onAdded(result.data.data);
  }

  if (!open) {
    return (
      <Button variant="outline" className="h-9" onClick={() => setOpen(true)}>
        <Plus /> Add a deadline
      </Button>
    );
  }

  return (
    <form method="post" onSubmit={submit} className="space-y-3 rounded-lg border p-3">
      <FormError message={message} />
      <div className="grid gap-3 sm:grid-cols-[1fr_11rem]">
        <Field label="What’s due" name="title" placeholder="e.g. File the inventory" maxLength={150} required autoFocus error={errors.title} />
        <Field label="Due on" name="due_on" type="date" required error={errors.due_on} />
      </div>
      <div className="grid gap-3 sm:grid-cols-[11rem_1fr]">
        <div className="grid gap-1.5">
          <label htmlFor="new-deadline-owner" className="text-sm font-medium">
            Whose deadline
          </label>
          <select id="new-deadline-owner" name="owner" defaultValue="us" className={selectClass}>
            <option value="us">Ours</option>
            <option value="other_party">The other party’s</option>
          </select>
        </div>
        <Field label="Source (optional)" name="source_citation" placeholder="e.g. Court order of Nov 3" maxLength={255} error={errors.source_citation} />
      </div>
      <div className="flex gap-2">
        <Button type="submit" disabled={pending} className="h-9">
          {pending && <Spinner />}
          {pending ? "Adding…" : "Add deadline"}
        </Button>
        <Button type="button" variant="ghost" className="h-9" onClick={() => setOpen(false)}>
          Cancel
        </Button>
      </div>
    </form>
  );
}
