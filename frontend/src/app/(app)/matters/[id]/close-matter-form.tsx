"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { Field, FormError } from "@/components/form";
import { Button } from "@/components/ui/button";
import { send } from "@/lib/client-api";
import { Spinner } from "@/components/loading/spinner";

export function CloseMatterForm({ matterId }: { matterId: number }) {
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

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
      <Button variant="outline" className="h-9" onClick={() => setOpen(true)}>
        Close matter
      </Button>
    );
  }

  return (
    <form method="post" onSubmit={submit} className="space-y-3">
      <FormError message={message} />
      <div className="grid gap-3 sm:grid-cols-[1fr_12rem]">
        <Field label="Reason" name="closing_reason" placeholder="e.g. Plan signed, Petition dismissed" required autoFocus error={errors.closing_reason} />
        <Field label="Closed on" name="closed_on" type="date" error={errors.closed_on} />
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
