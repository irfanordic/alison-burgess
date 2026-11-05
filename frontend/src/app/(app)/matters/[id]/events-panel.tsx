"use client";

import { useState, type FormEvent } from "react";
import { confirmDialog } from "@/components/confirm-dialog";
import { Field, FormError } from "@/components/form";
import { Spinner } from "@/components/loading/spinner";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { clock } from "@/lib/calendar";
import { send } from "@/lib/client-api";
import { formatDate } from "@/lib/dates";
import { selectClass } from "@/lib/matters";
import type { EventKind, MatterEvent } from "@/lib/types";
import { cn } from "@/lib/utils";

type Props = { matterId: number; initial: MatterEvent[]; today: string; editable: boolean };

const KINDS: { value: EventKind; label: string }[] = [
  { value: "hearing", label: "Hearing" },
  { value: "meeting", label: "Meeting" },
  { value: "other", label: "Other" },
];

function byDateAndTime(a: MatterEvent, b: MatterEvent) {
  return a.date.localeCompare(b.date) || (a.starts_at ?? "").localeCompare(b.starts_at ?? "") || a.id - b.id;
}

function when(event: MatterEvent): string {
  if (!event.starts_at) return `${formatDate(event.date)} · all day`;
  return `${formatDate(event.date)} · ${clock(event.starts_at)}${event.ends_at ? `–${clock(event.ends_at)}` : ""}`;
}

export function EventsPanel({ matterId, initial, today, editable }: Props) {
  const [events, setEvents] = useState(initial);
  const [adding, setAdding] = useState(false);

  const live = events.filter((e) => !e.cancelled).sort(byDateAndTime);
  const upcoming = live.filter((e) => e.date >= today);
  const past = live.filter((e) => e.date < today).reverse();
  const cancelled = events.filter((e) => e.cancelled);

  function replace(updated: MatterEvent) {
    setEvents((current) => current.map((e) => (e.id === updated.id ? updated : e)));
  }

  return (
    <div className="space-y-4 text-sm">
      {upcoming.length === 0 && <p className="text-muted-foreground">Nothing scheduled.</p>}
      {upcoming.length > 0 && (
        <ul className="space-y-3">
          {upcoming.map((event) => (
            <EventRow key={event.id} event={event} editable={editable} onChange={replace} />
          ))}
        </ul>
      )}

      {(past.length > 0 || cancelled.length > 0) && (
        <details>
          <summary className="cursor-pointer text-xs text-muted-foreground hover:text-foreground">
            Past and cancelled ({past.length + cancelled.length})
          </summary>
          <ul className="mt-2 space-y-3">
            {[...past, ...cancelled].map((event) => (
              <EventRow key={event.id} event={event} editable={false} onChange={replace} />
            ))}
          </ul>
        </details>
      )}

      {editable &&
        (adding ? (
          <EventForm
            matterId={matterId}
            onDone={(created) => {
              if (created) setEvents((current) => [...current, created]);
              setAdding(false);
            }}
          />
        ) : (
          <Button variant="outline" className="h-9" onClick={() => setAdding(true)}>
            Schedule a hearing or meeting
          </Button>
        ))}
    </div>
  );
}

function EventRow({ event, editable, onChange }: { event: MatterEvent; editable: boolean; onChange: (event: MatterEvent) => void }) {
  const [editing, setEditing] = useState(false);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function cancel() {
    if (!(await confirmDialog({ title: `Cancel “${event.title}” on ${formatDate(event.date)}?`, description: "It stays in the matter's history.", confirmLabel: "Cancel it", cancelLabel: "Keep it", destructive: true }))) return;
    setPending(true);
    setError(null);
    const result = await send<{ data: MatterEvent }>("POST", `/api/events/${event.id}/cancel`);
    setPending(false);
    if (!result.ok) return setError(result.message);
    onChange(result.data.data);
  }

  if (editing) {
    return (
      <li>
        <EventForm
          event={event}
          onDone={(updated) => {
            if (updated) onChange(updated);
            setEditing(false);
          }}
        />
      </li>
    );
  }

  return (
    <li className="space-y-1">
      <FormError message={error} />
      <p className={cn("font-medium", event.cancelled && "text-muted-foreground line-through")}>
        <span className="mr-1.5 text-xs font-normal uppercase tracking-wide text-muted-foreground">{event.kind_label}</span>
        {event.title}
      </p>
      <p className="text-xs text-muted-foreground">
        {when(event)}
        {event.location && ` · ${event.location}`}
        {event.cancelled && " · cancelled"}
      </p>
      {editable && (
        <div className="flex gap-3 text-xs">
          <button type="button" className="underline-offset-4 hover:underline" onClick={() => setEditing(true)} disabled={pending}>
            Reschedule or edit
          </button>
          <button type="button" className="text-destructive underline-offset-4 hover:underline" onClick={() => void cancel()} disabled={pending}>
            {pending ? "Cancelling…" : "Cancel"}
          </button>
        </div>
      )}
    </li>
  );
}

/** Adds a new event (with matterId) or edits an existing one (with event). */
function EventForm({ matterId, event, onDone }: { matterId?: number; event?: MatterEvent; onDone: (event: MatterEvent | null) => void }) {
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const fields = Object.fromEntries(new FormData(e.currentTarget)) as Record<string, string>;
    const body = {
      kind: fields.kind,
      title: fields.title,
      date: fields.date,
      starts_at: fields.starts_at || null,
      ends_at: fields.ends_at || null,
      location: fields.location || null,
    };
    setPending(true);
    setMessage(null);
    setErrors({});
    const result = event
      ? await send<{ data: MatterEvent }>("PUT", `/api/events/${event.id}`, body)
      : await send<{ data: MatterEvent }>("POST", `/api/matters/${matterId}/events`, body);
    setPending(false);
    if (!result.ok) {
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      return;
    }
    onDone(result.data.data);
  }

  return (
    <form method="post" onSubmit={submit} className="space-y-3 rounded-md border p-3">
      <FormError message={message} />
      <div className="grid gap-3 sm:grid-cols-[9rem_1fr]">
        <div className="grid gap-1.5">
          <Label htmlFor={`kind-${event?.id ?? "new"}`}>Type</Label>
          <select id={`kind-${event?.id ?? "new"}`} name="kind" defaultValue={event?.kind ?? "hearing"} className={selectClass}>
            {KINDS.map((k) => (
              <option key={k.value} value={k.value}>
                {k.label}
              </option>
            ))}
          </select>
        </div>
        <Field id={`title-${event?.id ?? "new"}`} label="What" name="title" defaultValue={event?.title} placeholder="e.g. Commitment hearing" required error={errors.title} />
      </div>
      <div className="grid gap-3 sm:grid-cols-3">
        <Field id={`date-${event?.id ?? "new"}`} label="Date" name="date" type="date" defaultValue={event?.date} required error={errors.date} />
        <Field id={`starts-${event?.id ?? "new"}`} label="Starts (optional)" name="starts_at" type="time" defaultValue={event?.starts_at ?? ""} error={errors.starts_at} />
        <Field id={`ends-${event?.id ?? "new"}`} label="Ends (optional)" name="ends_at" type="time" defaultValue={event?.ends_at ?? ""} error={errors.ends_at} />
      </div>
      <Field id={`location-${event?.id ?? "new"}`} label="Where (optional)" name="location" defaultValue={event?.location ?? ""} placeholder="e.g. Norfolk Probate and Family Court, Courtroom 3" error={errors.location} />
      <p className="text-xs text-muted-foreground">Times are Boston time, as written on the court notice.</p>
      <div className="flex gap-2">
        <Button type="submit" disabled={pending} className="h-9">
          {pending && <Spinner />}
          {pending ? "Saving…" : event ? "Save changes" : "Schedule"}
        </Button>
        <Button type="button" variant="ghost" className="h-9" onClick={() => onDone(null)}>
          Cancel
        </Button>
      </div>
    </form>
  );
}
