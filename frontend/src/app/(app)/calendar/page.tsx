import { ChevronLeft, ChevronRight } from "lucide-react";
import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { LoadingRegion } from "@/components/loading/skeletons";
import { buttonVariants } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { type CalendarView, clock, isValidDate, monthGrid, shift, weekDays } from "@/lib/calendar";
import { backendGet } from "@/lib/server-api";
import type { CalendarData, CalendarItem } from "@/lib/types";
import { cn } from "@/lib/utils";

export const metadata: Metadata = { title: "Calendar · Alison Burgess" };

const WEEKDAYS = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"];
const MONTH_CELL_LIMIT = 3;
const monthTitle = new Intl.DateTimeFormat("en-US", { month: "long", year: "numeric", timeZone: "UTC" });
const dayTitle = new Intl.DateTimeFormat("en-US", { weekday: "long", month: "long", day: "numeric", timeZone: "UTC" });
// formatRange writes "Nov 1 – 7, 2026" or "Dec 27, 2026 – Jan 2, 2027", whichever fits.
const weekRange = new Intl.DateTimeFormat("en-US", { month: "short", day: "numeric", year: "numeric", timeZone: "UTC" });

/** Today at the firm (Boston). The backend has the same setting; this only picks which month to open. */
function firmToday(): string {
  return new Intl.DateTimeFormat("en-CA", { timeZone: "America/New_York" }).format(new Date());
}

export default function CalendarPage({ searchParams }: PageProps<"/calendar">) {
  return (
    <Suspense fallback={<CalendarSkeleton />}>
      <Calendar searchParams={searchParams} />
    </Suspense>
  );
}

async function Calendar({ searchParams }: { searchParams: PageProps<"/calendar">["searchParams"] }) {
  const params = await searchParams;
  const view: CalendarView = params.view === "week" ? "week" : "month";
  const date = typeof params.date === "string" && isValidDate(params.date) ? params.date : firmToday();

  const weeks = view === "month" ? monthGrid(date) : [weekDays(date)];
  const days = weeks.flat();
  const { data } = await backendGet<CalendarData>(`/api/calendar?from=${days[0]}&to=${days.at(-1)}`);

  const byDay = new Map<string, CalendarItem[]>();
  for (const item of data?.items ?? []) byDay.set(item.date, [...(byDay.get(item.date) ?? []), item]);

  const today = data?.today ?? firmToday();
  const month = date.slice(0, 7);
  const title = view === "month" ? monthTitle.format(new Date(`${date}T00:00:00Z`)) : weekRange.formatRange(new Date(`${days[0]}T00:00:00Z`), new Date(`${days[6]}T00:00:00Z`));
  const href = (d: string, v: CalendarView = view) => `/calendar?view=${v}&date=${d}`;
  // The phone list shows this month only (not the grid's spill-over days from the months around it).
  const listDays = view === "month" ? days.filter((d) => d.startsWith(month)) : days;

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold tracking-tight">Calendar</h1>
          <p className="text-sm text-muted-foreground" aria-live="polite">
            {title}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <nav aria-label="Change dates" className="flex items-center gap-1">
            <Link href={href(shift(date, view, -1))} className={buttonVariants({ variant: "outline", className: "size-9 p-0" })} aria-label={`Previous ${view}`}>
              <ChevronLeft />
            </Link>
            <Link href={href(today)} className={buttonVariants({ variant: "outline", className: "h-9" })}>
              Today
            </Link>
            <Link href={href(shift(date, view, 1))} className={buttonVariants({ variant: "outline", className: "size-9 p-0" })} aria-label={`Next ${view}`}>
              <ChevronRight />
            </Link>
          </nav>
          <nav aria-label="Calendar view" className="flex rounded-lg border p-0.5">
            {(["month", "week"] as const).map((v) => (
              <Link
                key={v}
                href={href(date, v)}
                aria-current={v === view ? "page" : undefined}
                className={cn("rounded-md px-3 py-1 text-sm capitalize", v === view ? "bg-primary text-primary-foreground" : "text-muted-foreground hover:text-foreground")}
              >
                {v}
              </Link>
            ))}
          </nav>
        </div>
      </div>

      <Legend />
      {!data && <p className="text-sm text-destructive">Couldn’t load the calendar. Try refreshing the page.</p>}

      {/* Tablet and desktop: the grid. */}
      <div className="hidden overflow-hidden rounded-xl border md:block">
        <div className="grid grid-cols-7 border-b bg-muted/50 text-xs font-medium text-muted-foreground">
          {WEEKDAYS.map((d) => (
            <div key={d} className="px-2 py-1.5">
              {d}
            </div>
          ))}
        </div>
        {weeks.map((week) => (
          <div key={week[0]} className="grid grid-cols-7 border-b last:border-b-0">
            {week.map((day) => {
              const items = byDay.get(day) ?? [];
              const shown = view === "month" ? items.slice(0, MONTH_CELL_LIMIT) : items;
              const outside = view === "month" && !day.startsWith(month);
              return (
                <div key={day} className={cn("space-y-1 border-r p-1.5 last:border-r-0", view === "month" ? "min-h-28" : "min-h-72", outside && "bg-muted/30")}>
                  <p className={cn("text-right text-xs", outside ? "text-muted-foreground/60" : "text-muted-foreground")}>
                    <span
                      className={cn("inline-grid size-6 place-items-center rounded-full", day === today && "bg-primary font-semibold text-primary-foreground")}
                      aria-label={dayTitle.format(new Date(`${day}T00:00:00Z`)) + (day === today ? " (today)" : "")}
                    >
                      {Number(day.slice(8))}
                    </span>
                  </p>
                  <ul className="space-y-1">
                    {shown.map((item) => (
                      <li key={`${item.type}-${item.id}`}>
                        <Chip item={item} />
                      </li>
                    ))}
                  </ul>
                  {items.length > shown.length && (
                    <Link href={href(day, "week")} className="block px-1 text-xs text-muted-foreground hover:underline">
                      +{items.length - shown.length} more
                    </Link>
                  )}
                </div>
              );
            })}
          </div>
        ))}
      </div>

      {/* Phones: a list of the days that have something on them. */}
      <div className="space-y-4 md:hidden">
        {listDays.every((day) => !byDay.get(day)?.length) && <p className="text-sm text-muted-foreground">Nothing scheduled this {view}.</p>}
        {listDays
          .filter((day) => byDay.get(day)?.length)
          .map((day) => (
            <section key={day} aria-labelledby={`day-${day}`} className="space-y-2">
              <h2 id={`day-${day}`} className={cn("text-sm font-medium", day === today && "text-primary")}>
                {dayTitle.format(new Date(`${day}T00:00:00Z`))}
                {day === today && " · Today"}
              </h2>
              <ul className="space-y-1.5">
                {byDay.get(day)!.map((item) => (
                  <li key={`${item.type}-${item.id}`}>
                    <Chip item={item} roomy />
                  </li>
                ))}
              </ul>
            </section>
          ))}
      </div>
    </div>
  );
}

const TYPE_STYLE: Record<CalendarItem["type"], string> = {
  deadline: "border-l-destructive bg-destructive/10",
  event: "border-l-sky-600 bg-sky-500/10",
  task: "border-l-muted-foreground/40 bg-muted",
};

function typeLabel(item: CalendarItem): string {
  if (item.type === "event") return item.kind === "hearing" ? "Hearing" : item.kind === "meeting" ? "Meeting" : "Appointment";
  return item.type === "deadline" ? "Deadline" : "Task";
}

function Chip({ item, roomy = false }: { item: CalendarItem; roomy?: boolean }) {
  return (
    <Link
      href={`/matters/${item.matter.id}`}
      title={`${typeLabel(item)}: ${item.title} — ${item.matter.reference} ${item.matter.title}`}
      className={cn(
        "block rounded border-l-4 text-xs outline-none hover:brightness-95 focus-visible:ring-2 focus-visible:ring-ring/50 dark:hover:brightness-125",
        roomy ? "p-2 text-sm" : "truncate px-1.5 py-0.5",
        TYPE_STYLE[item.type],
      )}
    >
      <span className="sr-only">{typeLabel(item)}: </span>
      {item.starts_at && <span className="font-medium">{clock(item.starts_at)} </span>}
      {item.title}
      {item.type === "deadline" && item.status !== "confirmed" && <span className="sr-only"> (not confirmed)</span>}
      {roomy && (
        <span className="mt-0.5 block text-xs text-muted-foreground">
          {typeLabel(item)} · {item.matter.reference} · {item.matter.title}
          {item.location && ` · ${item.location}`}
          {item.assignee && ` · ${item.assignee}`}
        </span>
      )}
    </Link>
  );
}

function Legend() {
  return (
    <ul className="flex flex-wrap gap-4 text-xs text-muted-foreground" aria-label="Legend">
      {(
        [
          ["deadline", "Deadlines"],
          ["event", "Hearings & meetings"],
          ["task", "Tasks"],
        ] as const
      ).map(([type, label]) => (
        <li key={type} className="flex items-center gap-1.5">
          <span className={cn("size-3 rounded-sm border-l-4", TYPE_STYLE[type])} aria-hidden />
          {label}
        </li>
      ))}
    </ul>
  );
}

function CalendarSkeleton() {
  return (
    <LoadingRegion label="Loading the calendar…" className="space-y-4">
      <Skeleton className="h-8 w-48" />
      <Skeleton className="h-4 w-72" />
      <Skeleton className="h-[32rem] w-full rounded-xl" />
    </LoadingRegion>
  );
}
