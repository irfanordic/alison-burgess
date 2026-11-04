"use client";

import { Download, PackageOpen } from "lucide-react";
import { useEffect, useState } from "react";
import { FormError } from "@/components/form";
import { Spinner } from "@/components/loading/spinner";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { send } from "@/lib/client-api";
import { formatBytes } from "@/lib/documents";
import type { DataExport } from "@/lib/types";

const timeFormat = new Intl.DateTimeFormat("en-US", { dateStyle: "medium", timeStyle: "short", timeZone: "America/New_York" });

const STATUS: Record<DataExport["status"], { label: string; variant: "default" | "secondary" | "destructive" | "outline" }> = {
  queued: { label: "Waiting to start", variant: "secondary" },
  running: { label: "Preparing", variant: "secondary" },
  ready: { label: "Ready", variant: "default" },
  failed: { label: "Failed", variant: "destructive" },
  expired: { label: "Deleted", variant: "outline" },
};

/** How often to check on an export that's being built. */
const POLL_MS = 5000;

export function ExportPanel({ initial }: { initial: DataExport[] }) {
  const [exports, setExports] = useState(initial);
  const [pending, setPending] = useState<"start" | number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const inProgress = exports.some((e) => e.status === "queued" || e.status === "running");

  // While one is being prepared, check every few seconds so "Ready" appears without a refresh.
  useEffect(() => {
    if (!inProgress) return;
    const timer = window.setInterval(async () => {
      const result = await send<{ data: DataExport[] }>("GET", "/api/exports");
      if (result.ok) setExports(result.data.data);
    }, POLL_MS);
    return () => window.clearInterval(timer);
  }, [inProgress]);

  async function start() {
    setPending("start");
    setError(null);
    const result = await send<{ data: DataExport }>("POST", "/api/exports");
    setPending(null);
    if (!result.ok) return setError(result.message);
    setExports((current) => [result.data.data, ...current]);
  }

  /** A short-lived signed link, then a temporary <a> click: the browser saves the ZIP and stays here. */
  async function download(item: DataExport) {
    setPending(item.id);
    setError(null);
    const result = await send<{ url: string }>("POST", `/api/exports/${item.id}/link`);
    setPending(null);
    if (!result.ok) return setError(result.message);
    const link = window.document.createElement("a");
    link.href = `/backend${result.data.url}`;
    link.click();
  }

  return (
    <div className="space-y-6">
      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <PackageOpen className="size-5" aria-hidden /> Export everything
          </CardTitle>
          <CardDescription>
            Contacts, matters, deadlines, tasks, time, invoices, payments, filed emails, the audit log and every version of every document, in
            one ZIP file. It can take a few minutes. Passwords and connection secrets are never included.
          </CardDescription>
        </CardHeader>
        <CardContent className="space-y-3">
          <FormError message={error} />
          <Button onClick={start} disabled={pending !== null || inProgress} className="h-9">
            {pending === "start" && <Spinner />}
            {inProgress ? "Preparing an export…" : "Export everything"}
          </Button>
          <p className="text-xs text-muted-foreground">
            The file holds confidential client information. Keep it somewhere safe. We delete it from our servers after 7 days.
          </p>
        </CardContent>
      </Card>

      {exports.length > 0 && (
        <section aria-labelledby="past-exports" className="space-y-2">
          <h2 id="past-exports" className="text-sm font-medium text-muted-foreground">
            Recent exports
          </h2>
          <ul className="divide-y rounded-lg border" aria-live="polite">
            {exports.map((item) => (
              <li key={item.id} className="flex flex-wrap items-center justify-between gap-3 px-3 py-3 text-sm">
                <div className="min-w-0 space-y-0.5">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="font-medium">{timeFormat.format(new Date(item.created_at))}</span>
                    <Badge variant={STATUS[item.status].variant}>{STATUS[item.status].label}</Badge>
                  </div>
                  <p className="text-xs text-muted-foreground">
                    {item.requested_by && <>By {item.requested_by}</>}
                    {item.size !== null && <> · {formatBytes(item.size)}</>}
                    {item.file_count !== null && <> · {item.file_count} document file{item.file_count === 1 ? "" : "s"}</>}
                    {item.downloadable && item.expires_at && <> · Available until {timeFormat.format(new Date(item.expires_at))}</>}
                  </p>
                  {item.error && <p className="text-xs text-destructive">{item.error}</p>}
                </div>
                {item.downloadable && (
                  <Button variant="outline" onClick={() => download(item)} disabled={pending !== null} className="h-9">
                    {pending === item.id ? <Spinner /> : <Download aria-hidden />}
                    Download
                  </Button>
                )}
              </li>
            ))}
          </ul>
        </section>
      )}
    </div>
  );
}
