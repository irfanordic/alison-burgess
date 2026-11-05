import type { Metadata } from "next";
import { Suspense } from "react";
import { TableSkeleton } from "@/components/loading/skeletons";
import { Pagination } from "@/components/pagination";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { pageParam } from "@/lib/pagination";
import { backendGet } from "@/lib/server-api";

export const metadata: Metadata = { title: "Audit log · Alison Burgess" };

type AuditEntry = {
  id: number;
  action: string;
  user: { id: number; name: string } | null;
  ip_address: string | null;
  metadata: Record<string, unknown> | null;
  created_at: string;
};

/** Laravel's plain paginator (no API Resource), so the page numbers sit at the top level. */
type Page = { data: AuditEntry[]; current_page: number; last_page: number; per_page: number; total: number };

const timeFormat = new Intl.DateTimeFormat("en-US", { dateStyle: "medium", timeStyle: "short" });

/** "auth.login_failed" → "Login failed" */
function describe(action: string) {
  const words = action.split(".").pop()!.replaceAll("_", " ");
  return words[0].toUpperCase() + words.slice(1);
}

export default function AuditLogPage({ searchParams }: PageProps<"/settings/audit-log">) {
  return (
    <div className="space-y-6">
      <div className="space-y-1">
        <h1 className="text-2xl font-semibold tracking-tight">Audit log</h1>
        <p className="text-sm text-muted-foreground">
          A permanent record of sign-ins and changes in your firm. Entries can&apos;t be edited or deleted.
        </p>
      </div>
      <Suspense fallback={<TableSkeleton label="Loading the audit log…" columns={[{ label: "When" }, { label: "Who" }, { label: "What" }, { label: "Details", className: "hidden sm:table-cell" }]} />}>
        <AuditTable searchParams={searchParams} />
      </Suspense>
    </div>
  );
}

async function AuditTable({ searchParams }: { searchParams: PageProps<"/settings/audit-log">["searchParams"] }) {
  const page = pageParam((await searchParams).page);
  const { status, data } = await backendGet<Page>(`/api/audit-logs?page=${page}`);

  if (status === 403) {
    return <p className="text-sm text-muted-foreground">Only firm owners can view the audit log.</p>;
  }
  if (!data) {
    return <p className="text-sm text-destructive">Couldn&apos;t load the audit log. Please refresh.</p>;
  }

  return (
    <div className="space-y-4">
      <div className="overflow-x-auto rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>When</TableHead>
              <TableHead>Who</TableHead>
              <TableHead>What</TableHead>
              <TableHead className="hidden sm:table-cell">Details</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {data.data.map((entry) => (
              <TableRow key={entry.id}>
                <TableCell className="whitespace-nowrap text-muted-foreground">{timeFormat.format(new Date(entry.created_at))}</TableCell>
                <TableCell>{entry.user?.name ?? "—"}</TableCell>
                <TableCell>
                  {describe(entry.action)}
                  <span className="ml-2 font-mono text-xs text-muted-foreground">{entry.action}</span>
                </TableCell>
                <TableCell className="hidden font-mono text-xs text-muted-foreground sm:table-cell">
                  {entry.metadata ? JSON.stringify(entry.metadata) : entry.ip_address}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>
      <Pagination path="/settings/audit-log" page={page} lastPage={data.last_page} perPage={data.per_page} total={data.total} noun="entries" />
    </div>
  );
}
