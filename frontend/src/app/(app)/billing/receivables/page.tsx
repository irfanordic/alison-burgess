import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { CardsSkeleton } from "@/components/loading/skeletons";
import { Card, CardContent } from "@/components/ui/card";
import { formatDate, longDate, shortDate } from "@/lib/dates";
import { BUCKET_TONE, overdueText } from "@/lib/invoices";
import { backendGet } from "@/lib/server-api";
import { formatMoney } from "@/lib/time";
import type { Receivables } from "@/lib/types";
import { cn } from "@/lib/utils";
import { BillingTabs } from "../billing-tabs";

export const metadata: Metadata = { title: "Who owes what · Alison Burgess" };

export default function ReceivablesPage() {
  return (
    <div className="max-w-4xl space-y-6">
      <div className="space-y-1">
        <h1 className="text-2xl font-semibold tracking-tight">Billing</h1>
        <p className="text-sm text-muted-foreground">Unpaid invoices, most overdue first: your follow-up list.</p>
      </div>
      <BillingTabs current="receivables" />
      <Suspense fallback={<CardsSkeleton label="Adding up what's owed…" cards={2} lines={4} />}>
        <Report />
      </Suspense>
    </div>
  );
}

async function Report() {
  const { status, data } = await backendGet<Receivables>("/api/receivables");
  if (status === 403 || !data) notFound();

  return (
    <div className="space-y-6">
      <Card>
        <CardContent className="space-y-4">
          <div>
            <p className="text-xs text-muted-foreground">Owed to the firm as of {formatDate(data.as_of, longDate)}</p>
            <p className="text-2xl font-semibold tabular-nums">{formatMoney(data.total_cents)}</p>
          </div>
          <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-5">
            {data.buckets.map((bucket) => (
              <div key={bucket.key}>
                <dt className="text-xs text-muted-foreground">{bucket.label}</dt>
                <dd className={cn("tabular-nums", bucket.balance_cents > 0 && BUCKET_TONE[bucket.key])}>{formatMoney(bucket.balance_cents)}</dd>
              </div>
            ))}
          </dl>
        </CardContent>
      </Card>

      {data.data.length === 0 ? (
        <p className="text-sm text-muted-foreground">Nothing is owed. Every issued invoice is paid. 🎉</p>
      ) : (
        <ul className="space-y-3">
          {data.data.map((row) => (
            <li key={row.matter.id}>
              <Card>
                <CardContent className="space-y-2 text-sm">
                  <div className="flex flex-wrap items-baseline justify-between gap-2">
                    <div>
                      <p className="font-medium">{row.clients.join(", ") || "No client"}</p>
                      <Link href={`/matters/${row.matter.id}`} className="text-xs text-muted-foreground hover:underline">
                        {row.matter.reference} {row.matter.title}
                      </Link>
                    </div>
                    <p className="text-base font-semibold tabular-nums">{formatMoney(row.balance_cents)}</p>
                  </div>
                  <ul className="divide-y border-t">
                    {row.invoices.map((invoice) => (
                      <li key={invoice.id}>
                        <Link href={`/invoices/${invoice.id}`} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2 hover:bg-muted/50">
                          <span className="w-28 font-mono text-xs">{invoice.number}</span>
                          <span className="text-xs text-muted-foreground">due {formatDate(invoice.due_on, shortDate)}</span>
                          <span className={cn("text-xs", BUCKET_TONE[invoice.bucket])}>{overdueText(invoice.days_overdue)}</span>
                          <span className="ml-auto tabular-nums">
                            {formatMoney(invoice.balance_cents)}
                            {invoice.balance_cents !== invoice.total_cents && <span className="text-xs text-muted-foreground"> of {formatMoney(invoice.total_cents)}</span>}
                          </span>
                        </Link>
                      </li>
                    ))}
                  </ul>
                </CardContent>
              </Card>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
