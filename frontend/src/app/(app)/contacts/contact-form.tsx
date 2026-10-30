"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { Field, FormError } from "@/components/form";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { send } from "@/lib/client-api";
import type { Contact, ContactType } from "@/lib/types";
import { Spinner } from "@/components/loading/spinner";

const textareaClass =
  "min-h-20 w-full rounded-lg border border-input bg-transparent px-2.5 py-2 text-sm outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 aria-invalid:border-destructive dark:bg-input/30";

/** Create (no `contact`) or edit (with `contact`). One form, two modes. */
export function ContactForm({ contact }: { contact?: Contact }) {
  const router = useRouter();
  const [type, setType] = useState<ContactType>(contact?.type ?? "person");
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = Object.fromEntries(new FormData(event.currentTarget)) as Record<string, string>;
    // "One per line" in the textarea → an array for the API.
    const aliases = (form.aliases ?? "").split("\n").map((alias) => alias.trim()).filter(Boolean);

    setPending(true);
    setMessage(null);
    setErrors({});

    const result = contact
      ? await send<{ data: Contact }>("PUT", `/api/contacts/${contact.id}`, { ...form, type, aliases })
      : await send<{ data: Contact }>("POST", "/api/contacts", { ...form, type, aliases });

    setPending(false);

    if (!result.ok) {
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      return;
    }

    router.push(`/contacts/${result.data.data.id}`);
    router.refresh();
  }

  return (
    <form method="post" onSubmit={submit} className="space-y-6">
      <FormError message={message} />

      <fieldset className="space-y-2">
        <legend className="text-sm font-medium">This contact is a…</legend>
        <div className="flex gap-2">
          {(["person", "organization"] as const).map((option) => (
            <Button
              key={option}
              type="button"
              variant={type === option ? "default" : "outline"}
              aria-pressed={type === option}
              onClick={() => setType(option)}
              className="h-9 capitalize"
            >
              {option}
            </Button>
          ))}
        </div>
      </fieldset>

      {type === "person" ? (
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="First name" name="first_name" defaultValue={contact?.first_name ?? ""} required autoFocus error={errors.first_name} />
          <Field label="Last name" name="last_name" defaultValue={contact?.last_name ?? ""} required error={errors.last_name} />
          <Field label="Date of birth" name="date_of_birth" type="date" defaultValue={contact?.date_of_birth ?? ""} error={errors.date_of_birth} />
        </div>
      ) : (
        <Field
          label="Organization name"
          name="organization_name"
          defaultValue={contact?.organization_name ?? ""}
          placeholder="e.g. Suffolk Probate and Family Court"
          required
          autoFocus
          error={errors.organization_name}
        />
      )}

      <div className="grid gap-1.5">
        <Label htmlFor="aliases">Other names (one per line)</Label>
        <textarea
          id="aliases"
          name="aliases"
          rows={2}
          defaultValue={contact?.aliases.join("\n") ?? ""}
          placeholder="Maiden name, former name, also known as…"
          aria-describedby="aliases-help"
          className={textareaClass}
        />
        <p id="aliases-help" className="text-xs text-muted-foreground">
          Used by conflict checks, so a person is found under every name they&apos;ve used.
        </p>
      </div>

      <div className="grid gap-4 sm:grid-cols-2">
        <Field label="Email" name="email" type="email" defaultValue={contact?.email ?? ""} error={errors.email} />
        <Field label="Phone" name="phone" type="tel" defaultValue={contact?.phone ?? ""} error={errors.phone} />
      </div>

      <fieldset className="grid gap-4 sm:grid-cols-6">
        <legend className="mb-2 text-sm font-medium">Address</legend>
        <div className="sm:col-span-6">
          <Field label="Street address" name="address_line1" defaultValue={contact?.address_line1 ?? ""} autoComplete="off" error={errors.address_line1} />
        </div>
        <div className="sm:col-span-6">
          <Field label="Apartment, suite, etc." name="address_line2" defaultValue={contact?.address_line2 ?? ""} autoComplete="off" error={errors.address_line2} />
        </div>
        <div className="sm:col-span-3">
          <Field label="City" name="city" defaultValue={contact?.city ?? ""} autoComplete="off" error={errors.city} />
        </div>
        <div className="sm:col-span-1">
          <Field label="State" name="state" maxLength={2} defaultValue={contact?.state ?? "MA"} autoComplete="off" error={errors.state} />
        </div>
        <div className="sm:col-span-2">
          <Field label="ZIP" name="postal_code" defaultValue={contact?.postal_code ?? ""} autoComplete="off" error={errors.postal_code} />
        </div>
      </fieldset>

      <div className="grid gap-1.5">
        <Label htmlFor="notes">Notes</Label>
        <textarea id="notes" name="notes" rows={4} defaultValue={contact?.notes ?? ""} className={textareaClass} />
      </div>

      <div className="flex gap-2">
        <Button type="submit" disabled={pending} className="h-9">
          {pending && <Spinner />}
          {pending ? "Saving…" : contact ? "Save changes" : "Create contact"}
        </Button>
        <Button type="button" variant="ghost" className="h-9" onClick={() => router.back()}>
          Cancel
        </Button>
      </div>
    </form>
  );
}
