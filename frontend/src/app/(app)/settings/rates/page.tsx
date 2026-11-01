import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { CardsSkeleton } from "@/components/loading/skeletons";
import { backendGet, getCurrentUser } from "@/lib/server-api";
import type { InvoiceSettings, RateSettings } from "@/lib/types";
import { InvoiceDetailsForm } from "./invoice-details-form";
import { RatesEditor } from "./rates-editor";

export const metadata: Metadata = { title: "Rates & invoices · Alison Burgess" };

export default function RatesPage() {
  return (
    <div className="max-w-2xl space-y-6">
      <div className="space-y-1">
        <h1 className="text-2xl font-semibold tracking-tight">Rates &amp; invoices</h1>
        <p className="text-sm text-muted-foreground">
          Your hourly rates and how time is rounded. Each matter can use a tier; new time on it is logged at that tier’s rate.
          Changing a rate only affects time logged afterwards.
        </p>
      </div>
      <Suspense fallback={<CardsSkeleton label="Loading rates…" cards={2} lines={3} />}>
        <Settings />
      </Suspense>
    </div>
  );
}

async function Settings() {
  const [me, rates, invoices] = await Promise.all([
    getCurrentUser(),
    backendGet<RateSettings>("/api/rate-tiers"),
    backendGet<InvoiceSettings>("/api/settings/invoices"),
  ]);
  if (rates.status === 403 || !rates.data || !invoices.data) notFound();
  const editable = me.abilities.includes("manage-firm-settings");

  return (
    <div className="space-y-6">
      <RatesEditor initial={rates.data} editable={editable} />
      <InvoiceDetailsForm initial={invoices.data} editable={editable} />
    </div>
  );
}
