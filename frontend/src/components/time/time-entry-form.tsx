"use client";

import { useState, type FormEvent } from "react";
import { Field, FormError } from "@/components/form";
import { Spinner } from "@/components/loading/spinner";
import { Button } from "@/components/ui/button";
import { send } from "@/lib/client-api";
import { allowsBillableTime, billableByDefault } from "@/lib/matters";
import { centsToInput, parseDuration, parseMoney } from "@/lib/time";
import type { TimeEntry } from "@/lib/types";
import { MatterPicker, type PickedMatter } from "./matter-picker";

type Props = {
  /** Fixed matter (matter page), or null to show a matter picker (Time page). */
  matter: PickedMatter | null;
  /** Editing an existing entry; otherwise a new one. */
  entry?: TimeEntry;
  today: string;
  /** Show the rate box (only people who can see billing may change it). */
  canSetRate: boolean;
  onSaved: (entry: TimeEntry) => void;
  onCancel?: () => void;
};

/** Log time by hand, or correct an entry. Durations are typed as hours ("1.3") or h:mm ("1:20"). */
export function TimeEntryForm({ matter: fixedMatter, entry, today, canSetRate, onSaved, onCancel }: Props) {
  const [picked, setPicked] = useState<PickedMatter | null>(null);
  const matter = fixedMatter ?? picked;
  const [billable, setBillable] = useState(entry?.billable ?? (matter ? billableByDefault(matter.payer_type) : true));
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const canBill = matter ? allowsBillableTime(matter.payer_type) : true;
  const prefix = entry ? `entry-${entry.id}-` : "new-entry-";

  function pick(next: PickedMatter | null) {
    setPicked(next);
    if (next) setBillable(billableByDefault(next.payer_type));
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const values = Object.fromEntries(new FormData(form)) as Record<string, string>;
    const minutes = parseDuration(values.duration ?? "");
    const rate = canSetRate && values.rate !== undefined ? parseMoney(values.rate) : undefined;

    const localErrors: Record<string, string[]> = {};
    if (minutes === null) localErrors.minutes = ["Enter hours like 1.3 or 1:20."];
    if (rate === null) localErrors.rate_cents = ["Enter a rate like 250 or 250.50."];
    if (Object.keys(localErrors).length) {
      setErrors(localErrors);
      return;
    }

    setPending(true);
    setMessage(null);
    setErrors({});
    const body = {
      ...(matter ? { matter_id: matter.id } : {}),
      worked_on: values.worked_on,
      minutes,
      description: values.description,
      billable: canBill && billable,
      ...(rate !== undefined && entry ? { rate_cents: rate } : {}),
    };
    const result = entry
      ? await send<{ data: TimeEntry }>("PUT", `/api/time-entries/${entry.id}`, body)
      : await send<{ data: TimeEntry }>("POST", "/api/time-entries", body);
    setPending(false);

    if (!result.ok) {
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      return;
    }
    if (!entry) {
      form.reset();
      setPicked(null);
    }
    onSaved(result.data.data);
  }

  return (
    <form method="post" onSubmit={submit} className="space-y-3">
      <FormError message={message} />
      {!fixedMatter && !entry && <MatterPicker value={picked} onChange={pick} error={errors.matter_id} />}
      <div className="grid gap-3 sm:grid-cols-[1fr_7rem]">
        <Field label="Date" name="worked_on" id={`${prefix}worked_on`} type="date" max={today} defaultValue={entry?.worked_on ?? today} required error={errors.worked_on} />
        <Field
          label="Hours"
          name="duration"
          id={`${prefix}duration`}
          inputMode="decimal"
          placeholder="1.3"
          defaultValue={entry?.hours ?? ""}
          required
          error={errors.minutes}
        />
      </div>
      <Field
        label="What did you do?"
        name="description"
        id={`${prefix}description`}
        defaultValue={entry?.description ?? ""}
        placeholder="e.g. Reviewed the medical certificate"
        maxLength={1000}
        required
        error={errors.description}
      />
      <div className="flex flex-wrap items-end gap-4">
        <label className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            checked={canBill && billable}
            disabled={!canBill}
            onChange={(event) => setBillable(event.target.checked)}
            className="size-4 accent-primary"
          />
          Billable
          {!canBill && <span className="text-xs text-muted-foreground">(pro bono matters are never billed)</span>}
        </label>
        {canSetRate && entry && entry.rate_cents !== undefined && (
          <div className="w-32">
            <Field label="Rate ($/hour)" name="rate" id={`${prefix}rate`} inputMode="decimal" defaultValue={centsToInput(entry.rate_cents)} error={errors.rate_cents} />
          </div>
        )}
      </div>
      {errors.billable && <p className="text-sm text-destructive">{errors.billable[0]}</p>}
      <div className="flex gap-2">
        <Button type="submit" disabled={pending} className="h-9">
          {pending && <Spinner />}
          {pending ? "Saving…" : entry ? "Save" : "Log time"}
        </Button>
        {onCancel && (
          <Button type="button" variant="ghost" className="h-9" onClick={onCancel}>
            Cancel
          </Button>
        )}
      </div>
    </form>
  );
}
