"use client";

import { useState, type FormEvent } from "react";
import { FormError } from "@/components/form";
import { Spinner } from "@/components/loading/spinner";
import { Button } from "@/components/ui/button";
import { send } from "@/lib/client-api";

const CHOICES: { days: number; label: string }[] = [
  { days: 30, label: "30 days before" },
  { days: 14, label: "14 days before" },
  { days: 7, label: "7 days before" },
  { days: 3, label: "3 days before" },
  { days: 1, label: "The day before" },
  { days: 0, label: "On the day" },
];

export function ReminderDaysForm({ initial, editable }: { initial: number[]; editable: boolean }) {
  const [selected, setSelected] = useState(initial);
  const [saved, setSaved] = useState(initial);
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const changed = [...selected].sort().join() !== [...saved].sort().join();

  function toggle(days: number) {
    setSelected((current) => (current.includes(days) ? current.filter((d) => d !== days) : [...current, days]));
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setPending(true);
    setMessage(null);
    const result = await send<{ offsets: number[] }>("PUT", "/api/settings/reminders", { offsets: selected });
    setPending(false);
    if (!result.ok) {
      setMessage(result.errors.offsets?.[0] ?? result.message);
      return;
    }
    setSelected(result.data.offsets);
    setSaved(result.data.offsets);
  }

  return (
    <form method="post" onSubmit={submit} className="space-y-4">
      <FormError message={message} />
      <fieldset className="grid gap-2 sm:grid-cols-2" disabled={!editable || pending}>
        <legend className="sr-only">Reminder days</legend>
        {CHOICES.map((choice) => (
          <label key={choice.days} className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={selected.includes(choice.days)} onChange={() => toggle(choice.days)} className="size-4 accent-primary" />
            {choice.label}
          </label>
        ))}
      </fieldset>
      {editable ? (
        <Button type="submit" disabled={pending || !changed} className="h-9">
          {pending && <Spinner />}
          {pending ? "Saving…" : "Save"}
        </Button>
      ) : (
        <p className="text-sm text-muted-foreground">Only firm owners can change these.</p>
      )}
    </form>
  );
}
