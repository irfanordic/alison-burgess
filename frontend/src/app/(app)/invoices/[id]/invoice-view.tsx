"use client";

import { Ban, Download, Send, Trash2, X } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { confirmDialog } from "@/components/confirm-dialog";
import { Field, FormError } from "@/components/form";
import { Spinner } from "@/components/loading/spinner";
import { Button, buttonVariants } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { send } from "@/lib/client-api";
import { formatDate, longDate, shortDate } from "@/lib/dates";
import { STATUS_TONE, linesBySection } from "@/lib/invoices";
import { formatMoney } from "@/lib/time";
import { overdueText } from "@/lib/invoices";
import type { Invoice } from "@/lib/types";
import { cn } from "@/lib/utils";
import { PaymentsPanel } from "./payments-panel";

/** The invoice as the client will see it, plus what can be done with it in its current status. */
export function InvoiceView({ initial, today }: { initial: Invoice; today: string }) {
  const router = useRouter();
  const [invoice, setInvoice] = useState(initial);
  const [error, setError] = useState<string | null>(null);
  const isDraft = invoice.status === "draft";
  const firm = invoice.firm;

  async function removeLine(lineId: number) {
    setError(null);
    const result = await send<{ data: Invoice }>("DELETE", `/api/invoice-lines/${lineId}`);
    if (!result.ok) setError(result.message);
    else setInvoice(result.data.data);
  }

  async function deleteDraft() {
    if (!(await confirmDialog({ title: "Delete this draft?", description: "Its time and expenses go back to unbilled.", confirmLabel: "Delete draft", destructive: true }))) return;
    const result = await send("DELETE", `/api/invoices/${invoice.id}`);
    if (!result.ok) {
      setError(result.message);
      return;
    }
    router.push(`/matters/${invoice.matter?.id}`);
    router.refresh();
  }

  return (
    <div className="max-w-4xl space-y-6">
      <div className="space-y-1">
        <Link href={invoice.matter ? `/matters/${invoice.matter.id}` : "/billing"} className="text-sm text-muted-foreground hover:underline">
          ← {invoice.matter ? `${invoice.matter.reference} ${invoice.matter.title}` : "Billing"}
        </Link>
        <h1 className="flex flex-wrap items-center gap-2 text-2xl font-semibold tracking-tight">
          {invoice.number ?? "Draft invoice"}
          <span className={cn("rounded px-2 py-0.5 text-sm font-normal", STATUS_TONE[invoice.status])}>{invoice.status_label}</span>
        </h1>
        {invoice.days_overdue > 0 && <p className="text-sm text-destructive">{overdueText(invoice.days_overdue)}</p>}
      </div>

      <FormError message={error} />

      <div className="flex flex-wrap items-start gap-2">
        {/* A plain link: the browser downloads the file through the /backend proxy with the login cookie. */}
        <a href={`/backend/api/invoices/${invoice.id}/pdf`} className={buttonVariants({ variant: "outline", className: "h-9" })}>
          <Download /> {isDraft ? "Preview PDF" : "Download PDF"}
        </a>
        {isDraft && (
          <Button variant="ghost" className="h-9" onClick={() => void deleteDraft()}>
            <Trash2 /> Delete draft
          </Button>
        )}
      </div>

      {isDraft && <IssueForm invoice={invoice} onIssued={setInvoice} />}
      {invoice.status === "sent" && <VoidForm invoice={invoice} onVoided={setInvoice} />}
      {invoice.status !== "draft" && invoice.status !== "void" && (
        <PaymentsPanel
          invoice={invoice}
          today={today}
          onChanged={(next) => {
            setInvoice(next);
            router.refresh();
          }}
        />
      )}
      {invoice.status === "void" && (
        <p className="rounded-lg border border-destructive/40 bg-destructive/5 p-3 text-sm">
          Voided{invoice.voided_at && ` on ${formatDate(invoice.voided_at, longDate)}`}: {invoice.void_reason}. Its time and expenses are unbilled again.
        </p>
      )}

      <Card>
        <CardContent className="space-y-6 text-sm">
          <div className="flex flex-wrap justify-between gap-6">
            <div>
              <p className="text-base font-semibold">{firm?.name}</p>
              {firm?.address && <p className="whitespace-pre-line">{firm.address}</p>}
              <p className="text-muted-foreground">{[firm?.phone, firm?.email].filter(Boolean).join(" · ")}</p>
            </div>
            <div className="text-right">
              <p className="text-base font-semibold">Invoice {invoice.number ?? "(draft)"}</p>
              {invoice.issued_on && <p>Issued {formatDate(invoice.issued_on, longDate)}</p>}
              {invoice.due_on && <p>Due {formatDate(invoice.due_on, longDate)}</p>}
            </div>
          </div>

          <div className="flex flex-wrap justify-between gap-6">
            <div>
              <p className="text-xs text-muted-foreground">Bill to</p>
              <p className="whitespace-pre-line">{invoice.bill_to || <span className="text-amber-700">No client on this matter</span>}</p>
            </div>
            {invoice.matter && (
              <div className="text-right">
                <p className="text-xs text-muted-foreground">Matter</p>
                <p>
                  {invoice.matter.reference} · {invoice.matter.title}
                </p>
              </div>
            )}
          </div>

          {linesBySection(invoice.lines ?? []).map((section) => (
            <section key={section.key} className="space-y-1">
              <h2 className="border-b pb-1 text-xs font-medium uppercase tracking-wide text-muted-foreground">{section.title}</h2>
              <div className="overflow-x-auto outline-none focus-visible:ring-3 focus-visible:ring-ring/50" tabIndex={0} role="region" aria-label="Invoice lines">
                <table className="w-full min-w-[32rem]">
                  <tbody>
                    {section.lines.map((line) => (
                      <tr key={line.id} className="border-b last:border-0">
                        <td className="w-24 py-2 align-top text-muted-foreground">{line.date && formatDate(line.date, shortDate)}</td>
                        <td className="py-2 align-top">
                          {line.description}
                          {line.timekeeper && <span className="block text-xs text-muted-foreground">{line.timekeeper}</span>}
                        </td>
                        <td className="w-28 py-2 text-right align-top tabular-nums text-muted-foreground">
                          {line.hours && `${line.hours} h × ${formatMoney(line.rate_cents ?? 0)}`}
                        </td>
                        <td className="w-24 py-2 text-right align-top tabular-nums">{formatMoney(line.amount_cents)}</td>
                        {isDraft && (
                          <td className="w-8 py-1 text-right align-top">
                            <Button variant="ghost" size="icon-sm" aria-label={`Remove line: ${line.description}`} onClick={() => void removeLine(line.id)}>
                              <X />
                            </Button>
                          </td>
                        )}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </section>
          ))}
          {(invoice.lines ?? []).length === 0 && <p className="text-muted-foreground">No lines left. Delete this draft, or add work to the matter and create a new one.</p>}

          <dl className="ml-auto w-full max-w-xs space-y-1">
            {invoice.fees_cents > 0 && <Total label="Legal fees" cents={invoice.fees_cents} />}
            {invoice.expenses_cents > 0 && <Total label="Expenses" cents={invoice.expenses_cents} />}
            {invoice.pass_through_cents > 0 && <Total label="Pass-through costs" cents={invoice.pass_through_cents} />}
            <div className="flex justify-between border-t-2 border-foreground pt-2 text-base font-semibold">
              <dt>{invoice.paid_cents > 0 ? "Total" : "Total due"}</dt>
              <dd className="tabular-nums">{formatMoney(invoice.total_cents)}</dd>
            </div>
            {invoice.paid_cents > 0 && (
              <>
                <Total label="Paid" cents={-invoice.paid_cents} />
                <div className="flex justify-between border-t pt-2 text-base font-semibold">
                  <dt>{invoice.balance_cents === 0 ? "Paid in full" : "Balance due"}</dt>
                  <dd className="tabular-nums">{formatMoney(invoice.balance_cents)}</dd>
                </div>
              </>
            )}
          </dl>

          {invoice.notes && <p className="whitespace-pre-line">{invoice.notes}</p>}
          {firm?.footer && <p className="whitespace-pre-line border-t pt-3 text-muted-foreground">{firm.footer}</p>}
        </CardContent>
      </Card>
    </div>
  );
}

function Total({ label, cents }: { label: string; cents: number }) {
  return (
    <div className="flex justify-between">
      <dt className="text-muted-foreground">{label}</dt>
      <dd className="tabular-nums">{formatMoney(cents)}</dd>
    </div>
  );
}

/** Issuing gives the invoice its number and freezes it. Asking first, because it can't be undone (only voided). */
function IssueForm({ invoice, onIssued }: { invoice: Invoice; onIssued: (invoice: Invoice) => void }) {
  const router = useRouter();
  const [pending, setPending] = useState(false);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [message, setMessage] = useState<string | null>(null);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    // Read the form first: after an await, event.currentTarget is null.
    const dueOn = String(new FormData(event.currentTarget).get("due_on") ?? "");
    if (!(await confirmDialog({ title: "Issue this invoice?", description: "It gets its number and can no longer be changed, only voided.", confirmLabel: "Issue invoice" }))) return;
    setPending(true);
    setErrors({});
    setMessage(null);
    const result = await send<{ data: Invoice }>("POST", `/api/invoices/${invoice.id}/issue`, dueOn ? { due_on: dueOn } : {});
    setPending(false);
    if (!result.ok) {
      setErrors(result.errors);
      setMessage(result.errors.invoice?.[0] ?? (Object.keys(result.errors).length ? null : result.message));
      return;
    }
    onIssued(result.data.data);
    router.refresh();
  }

  return (
    <form method="post" onSubmit={submit} className="flex flex-wrap items-end gap-3 rounded-lg border p-3">
      <FormError message={message} />
      <div className="w-44">
        <Field label="Due date (optional)" name="due_on" id="due_on" type="date" error={errors.due_on} />
      </div>
      <Button type="submit" disabled={pending || (invoice.lines ?? []).length === 0} className="h-9">
        {pending ? <Spinner /> : <Send />}
        Issue invoice
      </Button>
      <p className="w-full text-xs text-muted-foreground">Leave the due date empty to use your firm’s payment terms. Issuing marks it as sent; email it to the client yourself for now.</p>
    </form>
  );
}

function VoidForm({ invoice, onVoided }: { invoice: Invoice; onVoided: (invoice: Invoice) => void }) {
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const [pending, setPending] = useState(false);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const reason = String(new FormData(event.currentTarget).get("reason") ?? "");
    setPending(true);
    setErrors({});
    const result = await send<{ data: Invoice }>("POST", `/api/invoices/${invoice.id}/void`, { reason });
    setPending(false);
    if (!result.ok) {
      setErrors(Object.keys(result.errors).length ? result.errors : { reason: [result.message] });
      return;
    }
    onVoided(result.data.data);
    router.refresh();
  }

  if (!open) {
    return (
      <Button variant="ghost" className="h-9 text-destructive" onClick={() => setOpen(true)}>
        <Ban /> Void invoice
      </Button>
    );
  }

  return (
    <form method="post" onSubmit={submit} className="space-y-3 rounded-lg border border-destructive/40 p-3">
      <p className="text-sm">
        Voiding cancels {invoice.number}. It stays in your records (marked void) and its time and expenses become unbilled, so you can create a
        corrected invoice.
      </p>
      <Field label="Why?" name="reason" id="void_reason" placeholder="e.g. Wrong client address" maxLength={500} required error={errors.reason ?? errors.invoice} />
      <div className="flex gap-2">
        <Button type="submit" variant="destructive" disabled={pending} className="h-9">
          {pending && <Spinner />}
          Void invoice
        </Button>
        <Button type="button" variant="ghost" className="h-9" onClick={() => setOpen(false)}>
          Cancel
        </Button>
      </div>
    </form>
  );
}
