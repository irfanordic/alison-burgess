import type { Metadata } from "next";
import { Suspense } from "react";
import { Skeleton } from "@/components/ui/skeleton";
import { backendGet } from "@/lib/server-api";
import type { DataExport } from "@/lib/types";
import { ExportPanel } from "./export-panel";

export const metadata: Metadata = { title: "Export · Alison Burgess" };

export default function ExportPage() {
  return (
    <div className="space-y-6">
      <div className="space-y-1">
        <h1 className="text-2xl font-semibold tracking-tight">Export your data</h1>
        <p className="text-sm text-muted-foreground">
          Your firm&apos;s data is yours. Download all of it at any time: a spreadsheet (CSV) for each kind of record, plus every document.
        </p>
      </div>
      <Suspense fallback={<Skeleton className="h-48 w-full" />}>
        <Exports />
      </Suspense>
    </div>
  );
}

async function Exports() {
  const { status, data } = await backendGet<{ data: DataExport[] }>("/api/exports");

  if (status === 403) {
    return <p className="text-sm text-muted-foreground">Only firm owners can export the firm&apos;s data.</p>;
  }
  if (!data) {
    return <p className="text-sm text-destructive">Couldn&apos;t load your exports. Please refresh.</p>;
  }

  return <ExportPanel initial={data.data} />;
}
