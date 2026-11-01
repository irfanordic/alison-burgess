"use client";

import { useState, type FormEvent } from "react";
import { Field, FormError } from "@/components/form";
import { Spinner } from "@/components/loading/spinner";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Label } from "@/components/ui/label";
import { send } from "@/lib/client-api";
import type { InvoiceSettings } from "@/lib/types";

const textareaClass =
  "w-full rounded-lg border border-input bg-transparent px-2.5 py-2 text-sm outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 disabled:opacity-60 dark:bg-input/30";

/** The letterhead and payment terms printed on every invoice. Copied onto each invoice when it's issued. */
export function InvoiceDetailsForm({ initial, editable }: { initial: InvoiceSettings; editable: boolean }) {
  const [settings, setSettings] = useState(initial);
  const [pending, setPending] = useState(false);
  const [saved, setSaved] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const values = Object.fromEntries(new FormData(event.currentTarget)) as Record<string, string>;
    setPending(true);
    setSaved(false);
    setMessage(null);
    setErrors({});
    const result = await send<InvoiceSettings>("PUT", "/api/settings/invoices", {
      invoice_address: values.invoice_address || null,
      invoice_email: values.invoice_email || null,
      invoice_phone: values.invoice_phone || null,
      invoice_footer: values.invoice_footer || null,
      invoice_due_days: Number(values.invoice_due_days),
    });
    setPending(false);
    if (!result.ok) {
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      return;
    }
    setSettings(result.data);
    setSaved(true);
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-base">On your invoices</CardTitle>
        <CardDescription>
          Printed at the top and bottom of every invoice, under “{settings.name}”. A sent invoice keeps the details it was issued with.
        </CardDescription>
      </CardHeader>
      <CardContent>
        <form method="post" onSubmit={submit} className="space-y-4">
          <FormError message={message} />
          <fieldset disabled={!editable || pending} className="space-y-4">
            <div className="grid gap-1.5">
              <Label htmlFor="invoice_address">Address</Label>
              <textarea id="invoice_address" name="invoice_address" rows={3} defaultValue={settings.invoice_address ?? ""} maxLength={500} className={textareaClass} />
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
              <Field label="Billing email" name="invoice_email" type="email" defaultValue={settings.invoice_email ?? ""} error={errors.invoice_email} />
              <Field label="Phone" name="invoice_phone" defaultValue={settings.invoice_phone ?? ""} maxLength={40} error={errors.invoice_phone} />
            </div>
            <div className="w-48">
              <Field label="Payment due after (days)" name="invoice_due_days" type="number" min={0} max={365} defaultValue={settings.invoice_due_days} required error={errors.invoice_due_days} />
            </div>
            <div className="grid gap-1.5">
              <Label htmlFor="invoice_footer">Footer (e.g. how to pay)</Label>
              <textarea id="invoice_footer" name="invoice_footer" rows={3} defaultValue={settings.invoice_footer ?? ""} maxLength={2000} className={textareaClass} />
            </div>
          </fieldset>
          {editable ? (
            <div className="flex items-center gap-3">
              <Button type="submit" disabled={pending} className="h-9">
                {pending && <Spinner />}
                {pending ? "Saving…" : "Save"}
              </Button>
              {saved && <span className="text-sm text-muted-foreground">Saved.</span>}
            </div>
          ) : (
            <p className="text-sm text-muted-foreground">Only firm owners can change these.</p>
          )}
        </form>
      </CardContent>
    </Card>
  );
}
