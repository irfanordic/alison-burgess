"use client";

import { Trash2 } from "lucide-react";
import { useState, type FormEvent } from "react";
import { confirmDialog } from "@/components/confirm-dialog";
import { Field, FormError } from "@/components/form";
import { Spinner } from "@/components/loading/spinner";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Label } from "@/components/ui/label";
import { send } from "@/lib/client-api";
import { formatDate, shortDate } from "@/lib/dates";
import { PAYMENT_METHODS } from "@/lib/invoices";
import { selectClass } from "@/lib/matters";
import { centsToInput, formatMoney, parseMoney } from "@/lib/time";
import type { Invoice } from "@/lib/types";

type Props = { invoice: Invoice; today: string; onChanged: (invoice: Invoice) => void };

/** Money received against an issued invoice. The status follows automatically. */
export function PaymentsPanel({ invoice, today, onChanged }: Props) {
  const [error, setError] = useState<string | null>(null);
  const payments = invoice.payments ?? [];
  const canPay = invoice.balance_cents > 0 && invoice.status !== "void";

  async function remove(paymentId: number) {
    if (!(await confirmDialog({ title: "Delete this payment?", description: "Only do this if it was recorded by mistake. The invoice's balance goes back up.", confirmLabel: "Delete payment", destructive: true }))) return;
    setError(null);
    const result = await send<{ data: Invoice }>("DELETE", `/api/payments/${paymentId}`);
    if (!result.ok) setError(result.message);
    else onChanged(result.data.data);
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-base">Payments</CardTitle>
      </CardHeader>
      <CardContent className="space-y-4 text-sm">
        <FormError message={error} />
        <p>
          <span className="font-medium">{formatMoney(invoice.paid_cents)}</span> paid ·{" "}
          <span className={invoice.balance_cents > 0 ? "font-medium" : "text-muted-foreground"}>{formatMoney(invoice.balance_cents)} still owed</span>
        </p>

        {payments.length > 0 && (
          <ul className="divide-y">
            {payments.map((payment) => (
              <li key={payment.id} className="flex items-start gap-3 py-2">
                <div className="min-w-0 flex-1">
                  <p>
                    {payment.method_label}
                    {payment.reference && <span className="text-muted-foreground"> · {payment.reference}</span>}
                  </p>
                  <p className="text-xs text-muted-foreground">
                    Received {formatDate(payment.received_on, shortDate)}
                    {payment.recorded_by && <> · recorded by {payment.recorded_by}</>}
                    {payment.note && <> · {payment.note}</>}
                  </p>
                </div>
                <span className="tabular-nums">{formatMoney(payment.amount_cents)}</span>
                <Button variant="ghost" size="icon-sm" aria-label={`Delete payment of ${formatMoney(payment.amount_cents)}`} onClick={() => void remove(payment.id)}>
                  <Trash2 />
                </Button>
              </li>
            ))}
          </ul>
        )}

        {canPay && <RecordPaymentForm invoice={invoice} today={today} onRecorded={onChanged} />}
      </CardContent>
    </Card>
  );
}

function RecordPaymentForm({ invoice, today, onRecorded }: { invoice: Invoice; today: string; onRecorded: (invoice: Invoice) => void }) {
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const values = Object.fromEntries(new FormData(event.currentTarget)) as Record<string, string>;
    const amount = parseMoney(values.amount ?? "");
    if (amount === null) {
      setErrors({ amount_cents: ["Enter an amount like 500 or 500.25."] });
      return;
    }

    setPending(true);
    setMessage(null);
    setErrors({});
    const result = await send<{ data: Invoice }>("POST", `/api/invoices/${invoice.id}/payments`, {
      received_on: values.received_on,
      amount_cents: amount,
      method: values.method,
      reference: values.reference || null,
    });
    setPending(false);
    if (!result.ok) {
      setErrors(result.errors);
      setMessage(result.errors.invoice?.[0] ?? (Object.keys(result.errors).length ? null : result.message));
      return;
    }
    onRecorded(result.data.data);
  }

  return (
    <form method="post" onSubmit={submit} className="space-y-3 border-t pt-4">
      <FormError message={message} />
      <div className="grid gap-3 sm:grid-cols-3">
        <Field label="Amount ($)" name="amount" id="payment_amount" inputMode="decimal" defaultValue={centsToInput(invoice.balance_cents)} required error={errors.amount_cents} />
        <Field label="Received on" name="received_on" id="payment_received_on" type="date" max={today} min={invoice.issued_on ?? undefined} defaultValue={today} required error={errors.received_on} />
        <div className="grid gap-1.5">
          <Label htmlFor="payment_method">Method</Label>
          <select id="payment_method" name="method" defaultValue="check" className={selectClass}>
            {PAYMENT_METHODS.map((method) => (
              <option key={method.value} value={method.value}>
                {method.label}
              </option>
            ))}
          </select>
        </div>
      </div>
      <Field label="Reference (optional)" name="reference" id="payment_reference" placeholder="e.g. Check #1042" maxLength={100} error={errors.reference} />
      <Button type="submit" disabled={pending} className="h-9">
        {pending && <Spinner />}
        {pending ? "Saving…" : "Record payment"}
      </Button>
    </form>
  );
}
