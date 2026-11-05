import { Plus, Search } from "lucide-react";
import type { Metadata } from "next";
import Form from "next/form";
import Link from "next/link";
import { Suspense } from "react";
import { TableSkeleton } from "@/components/loading/skeletons";
import { AutoSubmitSelect } from "@/components/auto-submit-select";
import { Pagination } from "@/components/pagination";
import { Badge } from "@/components/ui/badge";
import { buttonVariants } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { PRACTICE_AREAS, selectClass } from "@/lib/matters";
import { pageParam } from "@/lib/pagination";
import { backendGet } from "@/lib/server-api";
import { cn } from "@/lib/utils";
import type { Matter, Paginated } from "@/lib/types";

export const metadata: Metadata = { title: "Matters · Alison Burgess" };

const dateFormat = new Intl.DateTimeFormat("en-US", { dateStyle: "medium", timeZone: "UTC" });
const STATUSES = [
  { value: "open", label: "Open" },
  { value: "closed", label: "Closed" },
  { value: "all", label: "All" },
] as const;

export default function MattersPage({ searchParams }: PageProps<"/matters">) {
  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div className="space-y-1">
          <h1 className="text-2xl font-semibold tracking-tight">Matters</h1>
          <p className="text-sm text-muted-foreground">Every case and job your firm handles.</p>
        </div>
        <Link href="/matters/new" className={buttonVariants({ className: "h-9" })}>
          <Plus /> Open a matter
        </Link>
      </div>
      <Suspense fallback={<TableSkeleton label="Loading matters…" toolbar columns={[{ label: "Matter" }, { label: "Client", className: "hidden sm:table-cell" }, { label: "Practice area", className: "hidden md:table-cell" }, { label: "Stage", className: "hidden sm:table-cell" }, { label: "Responsible", className: "hidden lg:table-cell" }, { label: "Opened", className: "hidden md:table-cell" }]} />}>
        <MatterList searchParams={searchParams} />
      </Suspense>
    </div>
  );
}

async function MatterList({ searchParams }: { searchParams: PageProps<"/matters">["searchParams"] }) {
  const params = await searchParams;
  const pick = (key: string) => (typeof params[key] === "string" ? (params[key] as string) : "");
  const status = pick("status") || "open";
  const area = pick("practice_area");
  const q = pick("q");
  const page = pageParam(params.page);

  const query = new URLSearchParams({ status, ...(area ? { practice_area: area } : {}), ...(q ? { q } : {}), page: String(page) });
  const { data } = await backendGet<Paginated<Matter>>(`/api/matters?${query}`);

  const statusLink = (value: string) => `/matters?${new URLSearchParams({ status: value, ...(area ? { practice_area: area } : {}), ...(q ? { q } : {}) })}`;

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-3">
        <nav aria-label="Status" className="flex rounded-lg border p-0.5">
          {STATUSES.map((option) => (
            <Link
              key={option.value}
              href={statusLink(option.value)}
              aria-current={status === option.value ? "page" : undefined}
              className={cn("rounded-md px-3 py-1 text-sm", status === option.value ? "bg-muted font-medium" : "text-muted-foreground hover:text-foreground")}
            >
              {option.label}
            </Link>
          ))}
        </nav>
        <Form action="/matters" className="flex flex-1 flex-wrap gap-2">
          <input type="hidden" name="status" value={status} />
          <div className="relative min-w-48 flex-1 sm:max-w-xs">
            <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden />
            <Input name="q" type="search" defaultValue={q} placeholder="Title, number or person" aria-label="Search matters" className="h-9 pl-8" />
          </div>
          <AutoSubmitSelect name="practice_area" defaultValue={area} aria-label="Practice area" className={cn(selectClass, "w-auto")}>
            <option value="">All practice areas</option>
            {PRACTICE_AREAS.map((option) => (
              <option key={option.value} value={option.value}>
                {option.label}
              </option>
            ))}
          </AutoSubmitSelect>
          <button type="submit" className={buttonVariants({ variant: "outline", className: "h-9" })}>
            Search
          </button>
        </Form>
      </div>

      {!data ? (
        <p className="text-sm text-destructive">Couldn&apos;t load matters. Please refresh.</p>
      ) : data.data.length === 0 ? (
        // Past the last page, the pagination line below explains and links back instead.
        page === 1 && (
          <div className="rounded-lg border border-dashed p-10 text-center text-sm text-muted-foreground">
            {q || area ? "No matters match these filters." : status === "open" ? "No open matters. Open one when a client hires you." : "Nothing here yet."}
          </div>
        )
      ) : (
        <div className="overflow-x-auto rounded-lg border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Matter</TableHead>
                <TableHead className="hidden sm:table-cell">Client</TableHead>
                <TableHead className="hidden md:table-cell">Practice area</TableHead>
                <TableHead className="hidden sm:table-cell">Stage</TableHead>
                <TableHead className="hidden lg:table-cell">Responsible</TableHead>
                <TableHead className="hidden md:table-cell">Opened</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {data.data.map((matter) => (
                // The title link stretches over the whole row (its ::after box), so any part of the row opens the matter.
                <TableRow key={matter.id} className="relative">
                  <TableCell>
                    <Link href={`/matters/${matter.id}`} className="font-medium after:absolute after:inset-0 hover:underline">
                      {matter.title}
                    </Link>
                    <p className="flex items-center gap-2 text-xs text-muted-foreground">
                      <span className="font-mono">{matter.reference}</span>
                      {matter.status === "closed" && <Badge variant="secondary">Closed</Badge>}
                    </p>
                  </TableCell>
                  <TableCell className="hidden sm:table-cell">{matter.clients?.join(", ") || "—"}</TableCell>
                  <TableCell className="hidden text-muted-foreground md:table-cell">{matter.practice_area_label}</TableCell>
                  <TableCell className="hidden sm:table-cell">{matter.stage?.name ?? "—"}</TableCell>
                  <TableCell className="hidden text-muted-foreground lg:table-cell">{matter.responsible_user?.name ?? "—"}</TableCell>
                  <TableCell className="hidden whitespace-nowrap text-muted-foreground md:table-cell">
                    {dateFormat.format(new Date(matter.opened_on))}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      )}

      {data && (
        <Pagination
          path="/matters"
          filters={{ status, practice_area: area, q }}
          page={page}
          lastPage={data.meta.last_page}
          perPage={data.meta.per_page}
          total={data.meta.total}
          noun="matters"
        />
      )}
    </div>
  );
}
