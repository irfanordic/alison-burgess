import type { ReactNode } from "react";
import { Skeleton } from "@/components/ui/skeleton";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { cn } from "@/lib/utils";

/*
 * Placeholders shaped like the content that's on its way. Use them as
 * <Suspense fallback> so the page keeps its layout while data loads.
 * Every one announces what's loading to screen readers and waits 300 ms
 * before appearing, so fast answers never flash a skeleton.
 */

// Varied widths so rows look like text, not a striped block.
const WIDTHS = ["w-3/4", "w-1/2", "w-2/3", "w-2/5", "w-3/5"];

/** The wrapper every skeleton uses: a status region with a spoken label. */
export function LoadingRegion({ label, className, children }: { label: string; className?: string; children: ReactNode }) {
  return (
    <div role="status" className="loading-appear">
      <span className="sr-only">{label}</span>
      <div aria-hidden className={className}>
        {children}
      </div>
    </div>
  );
}

type Column = { label: string; className?: string };

/** A bordered table with the real column headings and placeholder rows. */
export function TableSkeleton({
  label,
  columns,
  rows = 5,
  toolbar = false,
}: {
  label: string;
  /** Same headings and responsive classes as the real table, so nothing shifts. */
  columns: Column[];
  rows?: number;
  /** Show a placeholder for the search/filter row above the table. */
  toolbar?: boolean;
}) {
  return (
    <LoadingRegion label={label} className="space-y-4">
      {toolbar && <Skeleton className="h-9 w-full max-w-sm" />}
      <div className="overflow-hidden rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              {columns.map((column) => (
                <TableHead key={column.label} className={column.className}>
                  {column.label}
                </TableHead>
              ))}
            </TableRow>
          </TableHeader>
          <TableBody>
            {Array.from({ length: rows }, (_, row) => (
              <TableRow key={row}>
                {columns.map((column, col) => (
                  <TableCell key={column.label} className={column.className}>
                    <Skeleton className={cn("h-4", WIDTHS[(row + col) % WIDTHS.length])} />
                  </TableCell>
                ))}
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>
    </LoadingRegion>
  );
}

/** A card: heading bar and a few lines of text. */
function CardShape({ lines = 3 }: { lines?: number }) {
  return (
    <div className="space-y-4 rounded-xl border p-6">
      <Skeleton className="h-5 w-40" />
      <div className="space-y-2.5">
        {Array.from({ length: lines }, (_, i) => (
          <Skeleton key={i} className={cn("h-4", WIDTHS[i % WIDTHS.length])} />
        ))}
      </div>
    </div>
  );
}

/** A stack of cards, e.g. settings pages. */
export function CardsSkeleton({ label, cards = 2, lines = 3 }: { label: string; cards?: number; lines?: number }) {
  return (
    <LoadingRegion label={label} className="space-y-6">
      {Array.from({ length: cards }, (_, i) => (
        <CardShape key={i} lines={lines} />
      ))}
    </LoadingRegion>
  );
}

/** A record's page: back link, title, then cards (optionally with a side column). */
export function DetailSkeleton({ label, aside = false, className }: { label: string; aside?: boolean; className?: string }) {
  return (
    <LoadingRegion label={label} className={cn("space-y-6", className)}>
      <div className="space-y-2">
        <Skeleton className="h-4 w-24" />
        <Skeleton className="h-8 w-72 max-w-full" />
        <Skeleton className="h-4 w-56 max-w-full" />
      </div>
      <div className={cn("grid gap-6", aside && "lg:grid-cols-[1fr_20rem]")}>
        <div className="space-y-6">
          <CardShape lines={4} />
          <CardShape lines={3} />
        </div>
        {aside && (
          <div className="space-y-6">
            <CardShape lines={2} />
            <CardShape lines={5} />
          </div>
        )}
      </div>
    </LoadingRegion>
  );
}

/** A form: labeled fields and a submit button. */
export function FormSkeleton({ label, fields = 5 }: { label: string; fields?: number }) {
  return (
    <LoadingRegion label={label} className="space-y-5">
      {Array.from({ length: fields }, (_, i) => (
        <div key={i} className="space-y-2">
          <Skeleton className="h-4 w-28" />
          <Skeleton className="h-9 w-full" />
        </div>
      ))}
      <Skeleton className="h-9 w-32" />
    </LoadingRegion>
  );
}

/** The pipeline: practice-area tabs, then stage columns with matter cards. */
export function BoardSkeleton({ label }: { label: string }) {
  const cardsPerColumn = [3, 2, 2, 1];
  return (
    <LoadingRegion label={label} className="space-y-4">
      <div className="flex gap-2 border-b pb-2">
        {[28, 20, 24, 32].map((w, i) => (
          <Skeleton key={i} className="h-6" style={{ width: `${w * 4}px` }} />
        ))}
      </div>
      <div className="flex gap-4 overflow-hidden">
        {cardsPerColumn.map((cards, i) => (
          <div key={i} className="w-64 shrink-0 space-y-3 rounded-lg bg-muted/40 p-3">
            <Skeleton className="h-4 w-32" />
            {Array.from({ length: cards }, (_, j) => (
              <Skeleton key={j} className="h-20 w-full bg-muted" />
            ))}
          </div>
        ))}
      </div>
    </LoadingRegion>
  );
}
