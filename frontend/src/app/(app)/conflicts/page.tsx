import { Plus } from "lucide-react";
import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { TableSkeleton } from "@/components/loading/skeletons";
import { Pagination } from "@/components/pagination";
import { buttonVariants } from "@/components/ui/button";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { pageParam } from "@/lib/pagination";
import { backendGet } from "@/lib/server-api";
import type { ConflictCheck, Paginated } from "@/lib/types";
import { DecisionBadge } from "./decision-badge";

export const metadata: Metadata = { title: "Conflict checks · Alison Burgess" };

const dateFormat = new Intl.DateTimeFormat("en-US", { dateStyle: "medium" });

export default function ConflictChecksPage({ searchParams }: PageProps<"/conflicts">) {
  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div className="space-y-1">
          <h1 className="text-2xl font-semibold tracking-tight">Conflict checks</h1>
          <p className="max-w-xl text-sm text-muted-foreground">
            Before taking a new matter, search every person involved against everyone your firm has ever dealt with —
            including former clients.
          </p>
        </div>
        <Link href="/conflicts/new" className={buttonVariants({ className: "h-9" })}>
          <Plus /> New check
        </Link>
      </div>
      <Suspense fallback={<TableSkeleton label="Loading conflict checks…" columns={[{ label: "Check" }, { label: "Matches", className: "hidden sm:table-cell" }, { label: "Run by", className: "hidden md:table-cell" }, { label: "Decision" }]} />}>
        <ChecksTable searchParams={searchParams} />
      </Suspense>
    </div>
  );
}

async function ChecksTable({ searchParams }: { searchParams: PageProps<"/conflicts">["searchParams"] }) {
  const page = pageParam((await searchParams).page);
  const { data } = await backendGet<Paginated<ConflictCheck>>(`/api/conflict-checks?page=${page}`);

  if (!data) {
    return <p className="text-sm text-destructive">Couldn&apos;t load conflict checks. Please refresh.</p>;
  }
  if (data.data.length === 0 && page === 1) {
    return (
      <div className="rounded-lg border border-dashed p-10 text-center text-sm text-muted-foreground">
        No conflict checks yet. Run one before opening your next matter.
      </div>
    );
  }

  return (
    <div className="space-y-4">
      <div className="overflow-x-auto rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Check</TableHead>
              <TableHead className="hidden sm:table-cell">Matches</TableHead>
              <TableHead className="hidden md:table-cell">Run by</TableHead>
              <TableHead>Decision</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {data.data.map((check) => (
              <TableRow key={check.id} className="relative">
                <TableCell>
                  <Link href={`/conflicts/${check.id}`} className="font-medium after:absolute after:inset-0 hover:underline">
                    {check.subject || check.parties.map((party) => party.name).join(", ")}
                  </Link>
                  <p className="text-xs text-muted-foreground">{dateFormat.format(new Date(check.created_at))}</p>
                </TableCell>
                <TableCell className="hidden sm:table-cell">{check.hit_count}</TableCell>
                <TableCell className="hidden text-muted-foreground md:table-cell">{check.created_by}</TableCell>
                <TableCell>
                  <DecisionBadge decision={check.decision} />
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>
      <Pagination path="/conflicts" page={page} lastPage={data.meta.last_page} perPage={data.meta.per_page} total={data.meta.total} noun="conflict checks" />
    </div>
  );
}
