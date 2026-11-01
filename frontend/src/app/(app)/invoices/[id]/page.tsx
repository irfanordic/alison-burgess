import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { DetailSkeleton } from "@/components/loading/skeletons";
import { backendGet } from "@/lib/server-api";
import type { Invoice } from "@/lib/types";
import { InvoiceView } from "./invoice-view";

export const metadata: Metadata = { title: "Invoice · Alison Burgess" };

export default function InvoicePage({ params }: PageProps<"/invoices/[id]">) {
  return (
    <Suspense fallback={<DetailSkeleton label="Loading the invoice…" className="max-w-4xl" />}>
      <Detail params={params} />
    </Suspense>
  );
}

async function Detail({ params }: { params: PageProps<"/invoices/[id]">["params"] }) {
  const { id } = await params;
  if (!/^\d+$/.test(id)) notFound();

  const { status, data } = await backendGet<{ data: Invoice; today: string }>(`/api/invoices/${id}`);
  // 403 (no billing access) looks the same as "doesn't exist" from here.
  if (status !== 200 || !data) notFound();

  return <InvoiceView key={JSON.stringify(data.data)} initial={data.data} today={data.today} />;
}
