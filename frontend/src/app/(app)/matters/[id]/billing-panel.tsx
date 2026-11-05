"use client";

import { Trash2 } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { confirmDialog } from "@/components/confirm-dialog";
import { Field, FormError } from "@/components/form";
import { Spinner } from "@/components/loading/spinner";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { send } from "@/lib/client-api";
import { formatDate, shortDate } from "@/lib/dates";
import { STATUS_TONE } from "@/lib/invoices";
import { allowsBillableTime } from "@/lib/matters";
import { centsToInput, formatMoney, parseMoney } from "@/lib/time";
import type { Expense, Invoice, MatterBilling, PayerType } from "@/lib/types";
import { cn } from "@/lib/utils";

type Props = { matterId: number; payer: PayerType; initial: MatterBilling };

/** Billing people only: what's unbilled, expenses, and the matter's invoices. */
export function BillingPanel({ matterId, payer, initial }: Props) {
  const [expenses, setExpenses] = useState(initial.expenses);
  const unbilledExpenses = expenses.filter((e) => e.billable && !e.invoice);

  return (
    <div className="space-y-6 text-sm">
      <section className="space-y-2">
        <h3 className="font-medium">Unbilled</h3>
        <dl className="grid gap-x-6 gap-y-1 sm:grid-cols-[auto_1fr]">
          <dt className="text-muted-foreground">Time</dt>
          <dd>
            {initial.unbilled_time.billable_hours} h · {formatMoney(initial.unbilled_time.billable_amount_cents ?? 0)}
            <span className="text-muted-foreground"> ({initial.unbilled_time.count} {initial.unbilled_time.count === 1 ? "entry" : "entries"})</span>
          </dd>
          <dt className="text-muted-foreground">Expenses</dt>
          <dd>{formatMoney(unbilledExpenses.reduce((sum, e) => sum + e.amount_cents, 0))}</dd>
          {initial.flat_fee && (
            <>
              <dt className="text-muted-foreground">Flat fee</dt>
              <dd>
                {initial.flat_fee.total_cents === null ? (
                  <span className="text-amber-700 dark:text-amber-400">Not set yet. Add it under Edit matter.</span>
                ) : (
                  <>
                    {formatMoney(initial.flat_fee.remaining_cents)} left
                    <span className="text-muted-foreground">
                      {" "}
                      of {formatMoney(initial.flat_fee.total_cents)} ({formatMoney(initial.flat_fee.invoiced_cents)} invoiced)
                    </span>
                  </>
                )}
              </dd>
            </>
          )}
        </dl>
        {initial.can_invoice ? (
          <CreateInvoice matterId={matterId} flatFeeRemaining={initial.flat_fee?.total_cents ? initial.flat_fee.remaining_cents : null} />
        ) : (
          <p className="text-muted-foreground">{initial.why_not}</p>
        )}
      </section>

      <section className="space-y-2">
        <h3 className="font-medium">Expenses</h3>
        <ExpenseList expenses={expenses} onDeleted={(id) => setExpenses((current) => current.filter((e) => e.id !== id))} />
        <AddExpense matterId={matterId} today={initial.today} canBill={allowsBillableTime(payer)} onAdded={(expense) => setExpenses((current) => [expense, ...current])} />
      </section>

      <section className="space-y-2">
        <h3 className="font-medium">Invoices</h3>
        <InvoiceList invoices={initial.invoices} />
      </section>
    </div>
  );
}

/** Creates a draft from everything unbilled, then opens it to review, trim and issue. */
function CreateInvoice({ matterId, flatFeeRemaining }: { matterId: number; flatFeeRemaining: number | null }) {
  const router = useRouter();
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const typed = new FormData(event.currentTarget).get("flat_fee");
    const flatFee = typed === null ? undefined : parseMoney(String(typed));
    if (flatFee === null) {
      setMessage("Enter the flat fee to bill like 1000 or 1000.50.");
      return;
    }

    setPending(true);
    setMessage(null);
    const result = await send<{ data: Invoice }>("POST", `/api/matters/${matterId}/invoices`, flatFee === undefined ? {} : { flat_fee_cents: flatFee });
    if (!result.ok) {
      setPending(false);
      setMessage(Object.values(result.errors)[0]?.[0] ?? result.message);
      return;
    }
    router.push(`/invoices/${result.data.data.id}`);
  }

  return (
    <form method="post" onSubmit={submit} className="space-y-3 pt-1">
      <FormError message={message} />
      {flatFeeRemaining !== null && flatFeeRemaining > 0 && (
        <div className="w-48">
          <Field label="Flat fee to bill now ($)" name="flat_fee" id="flat_fee_now" inputMode="decimal" defaultValue={centsToInput(flatFeeRemaining)} />
        </div>
      )}
      <Button type="submit" disabled={pending} className="h-9">
        {pending && <Spinner />}
        Create draft invoice
      </Button>
      <p className="text-xs text-muted-foreground">The draft takes all unbilled billable time and expenses. You can remove lines before issuing it.</p>
    </form>
  );
}

function ExpenseList({ expenses, onDeleted }: { expenses: Expense[]; onDeleted: (id: number) => void }) {
  const [error, setError] = useState<string | null>(null);

  async function remove(expense: Expense) {
    if (!(await confirmDialog({ title: `Delete “${expense.description}”?`, description: "The expense is removed from this matter.", confirmLabel: "Delete expense", destructive: true }))) return;
    const result = await send("DELETE", `/api/expenses/${expense.id}`);
    if (!result.ok) setError(result.message);
    else onDeleted(expense.id);
  }

  if (expenses.length === 0) return <p className="text-muted-foreground">No expenses yet.</p>;

  return (
    <>
      <FormError message={error} />
      <ul className="divide-y">
        {expenses.map((expense) => (
          <li key={expense.id} className="flex items-start gap-3 py-2">
            <div className="min-w-0 flex-1">
              <p className="break-words">{expense.description}</p>
              <p className="text-xs text-muted-foreground">
                {formatDate(expense.incurred_on, shortDate)}
                {expense.invoice && (
                  <>
                    {" · "}
                    <Link href={`/invoices/${expense.invoice.id}`} className="hover:underline">
                      on {expense.invoice.label}
                    </Link>
                  </>
                )}
              </p>
            </div>
            <div className="flex shrink-0 items-center gap-1">
              {expense.pass_through && <Badge variant="outline">Pass-through</Badge>}
              {!expense.billable && <Badge variant="secondary">Not billable</Badge>}
              <span className="tabular-nums">{formatMoney(expense.amount_cents)}</span>
              {expense.can_edit && (
                <Button variant="ghost" size="icon-sm" aria-label={`Delete expense: ${expense.description}`} onClick={() => void remove(expense)}>
                  <Trash2 />
                </Button>
              )}
            </div>
          </li>
        ))}
      </ul>
    </>
  );
}

function AddExpense({ matterId, today, canBill, onAdded }: { matterId: number; today: string; canBill: boolean; onAdded: (expense: Expense) => void }) {
  const [open, setOpen] = useState(false);
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const values = new FormData(form);
    const amount = parseMoney(String(values.get("amount") ?? ""));
    if (amount === null) {
      setErrors({ amount_cents: ["Enter an amount like 375 or 95.50."] });
      return;
    }

    setPending(true);
    setMessage(null);
    setErrors({});
    const result = await send<{ data: Expense }>("POST", `/api/matters/${matterId}/expenses`, {
      incurred_on: values.get("incurred_on"),
      description: values.get("description"),
      amount_cents: amount,
      pass_through: values.get("pass_through") === "on",
      billable: canBill && values.get("billable") === "on",
    });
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
        Add expense
      </Button>
    );
  }

  return (
    <form method="post" onSubmit={submit} className="space-y-3 rounded-lg border p-3">
      <FormError message={message} />
      <div className="grid gap-3 sm:grid-cols-[1fr_8rem]">
        <Field label="Date" name="incurred_on" id="expense_incurred_on" type="date" max={today} defaultValue={today} required error={errors.incurred_on} />
        <Field label="Amount ($)" name="amount" id="expense_amount" inputMode="decimal" placeholder="375" required error={errors.amount_cents} />
      </div>
      <Field label="What for?" name="description" id="expense_description" placeholder="e.g. Probate filing fee" maxLength={500} required error={errors.description} />
      <div className="flex flex-wrap gap-4">
        <label className="flex items-center gap-2">
          <input type="checkbox" name="pass_through" className="size-4 accent-primary" />
          Pass-through cost
          <span className="text-xs text-muted-foreground">(court or newspaper fee paid for the client: billed at cost, in its own section)</span>
        </label>
        <label className="flex items-center gap-2">
          <input type="checkbox" name="billable" defaultChecked={canBill} disabled={!canBill} className="size-4 accent-primary" />
          Billable
        </label>
      </div>
      <div className="flex gap-2">
        <Button type="submit" disabled={pending} className="h-9">
          {pending && <Spinner />}
          {pending ? "Saving…" : "Add expense"}
        </Button>
        <Button type="button" variant="ghost" className="h-9" onClick={() => setOpen(false)}>
          Cancel
        </Button>
      </div>
    </form>
  );
}

function InvoiceList({ invoices }: { invoices: Invoice[] }) {
  if (invoices.length === 0) return <p className="text-muted-foreground">No invoices yet.</p>;

  return (
    <ul className="divide-y">
      {invoices.map((invoice) => (
        <li key={invoice.id}>
          <Link href={`/invoices/${invoice.id}`} className="flex items-center gap-3 py-2 hover:bg-muted/50">
            <span className="font-mono text-xs">{invoice.label}</span>
            <span className={cn("rounded px-1.5 py-0.5 text-xs", STATUS_TONE[invoice.status])}>{invoice.status_label}</span>
            <span className="text-xs text-muted-foreground">{invoice.issued_on && formatDate(invoice.issued_on, shortDate)}</span>
            <span className="ml-auto tabular-nums">
              {formatMoney(invoice.total_cents)}
              {invoice.status === "partially_paid" && <span className="text-xs text-muted-foreground"> · {formatMoney(invoice.balance_cents)} owed</span>}
            </span>
          </Link>
        </li>
      ))}
    </ul>
  );
}
