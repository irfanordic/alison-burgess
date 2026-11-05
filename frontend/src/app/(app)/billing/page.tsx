import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { CardsSkeleton } from "@/components/loading/skeletons";
import { Pagination } from "@/components/pagination";
import { Card, CardContent } from "@/components/ui/card";
import { formatDate, shortDate } from "@/lib/dates";
import { STATUS_TONE } from "@/lib/invoices";
import { pageParam } from "@/lib/pagination";
import { backendGet } from "@/lib/server-api";
import { formatMoney } from "@/lib/time";
import type { Invoice, InvoiceStatus, Paginated } from "@/lib/types";
import { cn } from "@/lib/utils";
import { BillingTabs } from "./billing-tabs";

export const metadata: Metadata = { title: "Billing · Alison Burgess" };

const FILTERS: { value: InvoiceStatus | null; label: string }[] = [
  { value: null, label: "All" },
  { value: "draft", label: "Drafts" },
  { value: "sent", label: "Sent" },
  { value: "partially_paid", label: "Partially paid" },
  { value: "paid", label: "Paid" },
  { value: "void", label: "Void" },
];

export default function BillingPage({ searchParams }: PageProps<"/billing">) {
  return (
    <div className="max-w-4xl space-y-6">
      <div className="space-y-1">
        <h1 className="text-2xl font-semibold tracking-tight">Billing</h1>
        <p className="text-sm text-muted-foreground">Every invoice in the firm. Create one from a matter’s Billing card.</p>
      </div>
      <BillingTabs current="invoices" />
      <Suspense fallback={<CardsSkeleton label="Loading invoices…" cards={1} lines={6} />}>
        <Invoices searchParams={searchParams} />
      </Suspense>
    </div>
  );
}

async function Invoices({ searchParams }: { searchParams: PageProps<"/billing">["searchParams"] }) {
  const params = await searchParams;
  const current = FILTERS.find((filter) => filter.value === params.status)?.value ?? null;
  const page = pageParam(params.page);
  const query = new URLSearchParams({ ...(current ? { status: current } : {}), page: String(page) });
  const { status: code, data } = await backendGet<Paginated<Invoice>>(`/api/invoices?${query}`);
  if (code === 403 || !data) notFound();

  return (
    <div className="space-y-4">
      <nav aria-label="Filter invoices" className="flex flex-wrap gap-1">
        {FILTERS.map((filter) => (
          <Link
            key={filter.label}
            href={filter.value ? `/billing?status=${filter.value}` : "/billing"}
            aria-current={filter.value === current ? "page" : undefined}
            className={cn("rounded-md px-3 py-1.5 text-sm hover:bg-muted", filter.value === current && "bg-muted font-medium")}
          >
            {filter.label}
          </Link>
        ))}
      </nav>

      {/* Past the last page, the pagination line below explains and links back instead. */}
      {(page === 1 || data.data.length > 0) && (
        <Card>
          <CardContent>
            {data.data.length === 0 ? (
              <p className="text-sm text-muted-foreground">No invoices here yet.</p>
            ) : (
              <ul className="divide-y text-sm">
                {data.data.map((invoice) => (
                  <li key={invoice.id}>
                    <Link href={`/invoices/${invoice.id}`} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2.5 hover:bg-muted/50">
                      <span className="w-28 font-mono text-xs">{invoice.label}</span>
                      <span className={cn("rounded px-1.5 py-0.5 text-xs", STATUS_TONE[invoice.status])}>{invoice.status_label}</span>
                      <span className="min-w-0 flex-1 truncate">
                        {invoice.matter?.reference} {invoice.matter?.title}
                      </span>
                      <span className="text-xs text-muted-foreground">
                        {invoice.issued_on ? `Issued ${formatDate(invoice.issued_on, shortDate)}` : "Not issued"}
                        {invoice.due_on && ` · due ${formatDate(invoice.due_on, shortDate)}`}
                      </span>
                      <span className="w-28 text-right tabular-nums">
                        {formatMoney(invoice.total_cents)}
                        {invoice.status === "partially_paid" && <span className="block text-xs text-muted-foreground">{formatMoney(invoice.balance_cents)} owed</span>}
                      </span>
                    </Link>
                  </li>
                ))}
              </ul>
            )}
          </CardContent>
        </Card>
      )}

      <Pagination
        path="/billing"
        filters={{ status: current }}
        page={page}
        lastPage={data.meta.last_page}
        perPage={data.meta.per_page}
        total={data.meta.total}
        noun="invoices"
      />
    </div>
  );
}
