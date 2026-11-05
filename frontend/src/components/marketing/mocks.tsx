import { CalendarClock, Check, GripVertical, Pin, Timer } from "lucide-react";
import type { ReactNode } from "react";
import { cn } from "@/lib/utils";

/**
 * Product illustrations drawn with HTML instead of screenshots: they stay sharp,
 * load instantly and never go stale when the real UI changes colour.
 * Every name and number here is fictional (see CLAUDE.md).
 *
 * The dates tell one consistent story: a commitment petition filed Monday
 * 9 Nov 2026, Veterans Day on Wednesday 11 Nov, hearing due Tuesday 17 Nov.
 */

function MockWindow({ title, label, className, children }: { title: string; label: string; className?: string; children: ReactNode }) {
  return (
    // role="img" + aria-label: screen readers hear one sentence instead of every fake row.
    <figure role="img" aria-label={label} className={cn("overflow-hidden rounded-xl border bg-card shadow-xl shadow-black/5", className)}>
      <div className="flex items-center gap-2 border-b bg-muted/50 px-4 py-2.5">
        <span className="size-2.5 rounded-full bg-zinc-300" />
        <span className="size-2.5 rounded-full bg-zinc-300" />
        <span className="size-2.5 rounded-full bg-zinc-300" />
        <span className="ml-3 text-xs text-muted-foreground">{title}</span>
      </div>
      <div className="p-4 sm:p-5">{children}</div>
    </figure>
  );
}

function Pill({ tone, children }: { tone: "red" | "amber" | "zinc" | "green" | "navy"; children: ReactNode }) {
  const tones = {
    red: "bg-red-50 text-red-700 ring-red-200",
    amber: "bg-amber-50 text-amber-800 ring-amber-200",
    zinc: "bg-zinc-100 text-zinc-700 ring-zinc-200",
    green: "bg-emerald-50 text-emerald-700 ring-emerald-200",
    navy: "bg-navy/5 text-navy ring-navy/20",
  };
  return <span className={cn("rounded-full px-2 py-0.5 text-[11px] font-medium whitespace-nowrap ring-1 ring-inset", tones[tone])}>{children}</span>;
}

/* ---------- Hero: the dashboard ---------- */

const dashboardGroups = [
  {
    heading: "Commitment cases",
    pinned: true,
    rows: [{ title: "Commitment hearing must begin", matter: "Matter of J. Whitcombe", when: "Tue, Nov 17", tone: "red" as const, note: "G.L. c.123 §7(c)" }],
  },
  {
    heading: "Today",
    rows: [{ title: "Publish notice of appointment", matter: "Estate of Ruth Calloway", when: "Today", tone: "amber" as const, note: "MUPC" }],
  },
  {
    heading: "Next 7 days",
    rows: [
      { title: "Client review: draft trust", matter: "Hale Family Trust", when: "Mon, Nov 16", tone: "zinc" as const, note: "Task" },
      { title: "Guardian's care plan due", matter: "Guardianship of A. Brennan", when: "Wed, Nov 18", tone: "zinc" as const, note: "Other party" },
    ],
  },
];

export function DashboardMock() {
  return (
    <div className="relative mx-auto w-full max-w-xl sm:pb-20 lg:max-w-none">
      <MockWindow title="Dashboard" label="Dashboard showing a pinned commitment hearing deadline, today's tasks and the next seven days.">
        <div className="mb-4 flex items-center justify-between gap-3">
          <div>
            <p className="text-xs text-muted-foreground">Thursday, November 12</p>
            <p className="font-medium">Good morning, Dana</p>
          </div>
          <span className="flex items-center gap-1.5 rounded-full bg-navy px-2.5 py-1 text-[11px] font-medium text-white">
            <Timer className="size-3" />
            0:24 · Calloway estate
          </span>
        </div>
        <div className="space-y-4">
          {dashboardGroups.map((group) => (
            <div key={group.heading} className="space-y-2">
              <p className="flex items-center gap-1 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">
                {group.pinned && <Pin className="size-3" />}
                {group.heading}
              </p>
              {group.rows.map((row) => (
                <div
                  key={row.title}
                  className={cn(
                    "flex items-center justify-between gap-3 rounded-lg border px-3 py-2.5",
                    group.pinned && "border-red-200 bg-red-50/60",
                  )}
                >
                  <div className="min-w-0">
                    <p className="truncate text-sm font-medium">{row.title}</p>
                    <p className="truncate text-xs text-muted-foreground">
                      {row.matter} · {row.note}
                    </p>
                  </div>
                  <Pill tone={row.tone}>{row.when}</Pill>
                </div>
              ))}
            </div>
          ))}
        </div>
      </MockWindow>

      <div className="absolute bottom-0 -left-2 hidden w-60 rounded-xl border bg-card p-3.5 shadow-lg sm:block lg:-left-8">
        <p className="flex items-center gap-2 text-sm font-medium">
          <CalendarClock className="size-4 text-navy" />
          Veterans Day skipped
        </p>
        <p className="mt-1 text-xs text-muted-foreground">Nov 11 is a Massachusetts legal holiday, so it isn&apos;t counted.</p>
      </div>
    </div>
  );
}

/* ---------- Feature: the deadline engine ---------- */

const days = [
  { day: "Mon", date: 9, kind: "filed" },
  { day: "Tue", date: 10, kind: "count", n: 1 },
  { day: "Wed", date: 11, kind: "holiday" },
  { day: "Thu", date: 12, kind: "count", n: 2 },
  { day: "Fri", date: 13, kind: "count", n: 3 },
  { day: "Sat", date: 14, kind: "weekend" },
  { day: "Sun", date: 15, kind: "weekend" },
  { day: "Mon", date: 16, kind: "count", n: 4 },
  { day: "Tue", date: 17, kind: "due", n: 5 },
] as const;

export function DeadlineMock() {
  return (
    <MockWindow
      title="Matter of J. Whitcombe · Deadlines"
      label="A computed commitment hearing deadline counting five business days from November 9 and skipping a weekend and Veterans Day, due November 17."
    >
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p className="font-medium">Commitment hearing must begin</p>
          <p className="text-sm text-muted-foreground">5 business days after petition filed</p>
        </div>
        <Pill tone="amber">Unconfirmed</Pill>
      </div>

      <ol className="mt-5 grid grid-cols-9 gap-1 text-center">
        {days.map((d) => (
          <li
            key={d.date}
            className={cn(
              "flex flex-col items-center gap-1 rounded-md py-2 text-[10px] sm:text-xs",
              d.kind === "filed" && "bg-navy/10 text-navy",
              d.kind === "count" && "bg-muted",
              d.kind === "holiday" && "bg-amber-50 text-amber-800",
              d.kind === "weekend" && "text-muted-foreground/60",
              d.kind === "due" && "bg-navy text-white",
            )}
          >
            <span>{d.day}</span>
            <span className="text-sm font-semibold sm:text-base">{d.date}</span>
            <span className="h-3 leading-3 font-medium">
              {d.kind === "filed" ? "Filed" : d.kind === "holiday" ? "Hol." : "n" in d ? d.n : "–"}
            </span>
          </li>
        ))}
      </ol>

      <dl className="mt-5 grid gap-2 rounded-lg border p-3 text-sm sm:grid-cols-[auto_1fr] sm:gap-x-4">
        <dt className="text-muted-foreground">Rule</dt>
        <dd>Exclude filing day, weekends and MA legal holidays</dd>
        <dt className="text-muted-foreground">Source</dt>
        <dd>G.L. c.123 §7(c); Mass. R. Civ. P. 6</dd>
        <dt className="text-muted-foreground">Due</dt>
        <dd className="font-medium">Tuesday, November 17, 2026</dd>
      </dl>

      <div className="mt-4 flex justify-end">
        <span className="inline-flex items-center gap-1.5 rounded-lg bg-navy px-3 py-1.5 text-xs font-medium text-white">
          <Check className="size-3.5" />
          Confirm deadline
        </span>
      </div>
    </MockWindow>
  );
}

/* ---------- Feature: the pipeline board ---------- */

const columns = [
  { stage: "Intake", cards: [{ name: "Estate of H. Marsh", tag: "Voluntary" }, { name: "Estate of P. Lindqvist", tag: "Informal" }] },
  { stage: "Appointment", cards: [{ name: "Estate of Ruth Calloway", tag: "Informal", dragging: true }] },
  { stage: "Accounting", cards: [{ name: "Estate of D. Ferreira", tag: "Formal" }, { name: "Estate of M. Abara", tag: "Informal" }] },
  { stage: "Litigation", cards: [{ name: "Estate of G. Thorne", tag: "Formal" }] },
];

export function PipelineMock() {
  return (
    <MockWindow title="Pipeline · Probate" label="A probate pipeline board with columns Intake, Appointment, Accounting and Litigation, and a matter being dragged between them.">
      <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
        {columns.map((col) => (
          <div key={col.stage} className="space-y-2 rounded-lg bg-muted/70 p-2">
            <p className="flex items-center justify-between px-1 text-xs font-semibold">
              {col.stage}
              <span className="font-normal text-muted-foreground">{col.cards.length}</span>
            </p>
            {col.cards.map((card) => (
              <div
                key={card.name}
                className={cn(
                  "rounded-md border bg-card p-2 shadow-xs",
                  "dragging" in card && "rotate-2 border-navy/40 shadow-lg ring-2 ring-navy/20",
                )}
              >
                <p className="flex items-start gap-1 text-xs leading-snug font-medium">
                  <GripVertical className="mt-px size-3 shrink-0 text-muted-foreground" />
                  {card.name}
                </p>
                <div className="mt-2 pl-4">
                  <Pill tone="navy">{card.tag}</Pill>
                </div>
              </div>
            ))}
          </div>
        ))}
      </div>
    </MockWindow>
  );
}

/* ---------- Feature: billing ---------- */

export function InvoiceMock() {
  return (
    <MockWindow title="Invoice INV-0014" label="An invoice combining a flat probate fee, hourly accounting work and pass-through court costs billed at cost.">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p className="font-medium">Estate of Ruth Calloway</p>
          <p className="text-sm text-muted-foreground">Flat fee + hourly · Standard rate</p>
        </div>
        <Pill tone="green">Partially paid</Pill>
      </div>

      <table className="mt-5 w-full text-sm">
        <tbody className="[&_td]:py-2">
          <tr className="border-b">
            <td>Flat fee: informal probate</td>
            <td className="text-right tabular-nums">$2,500.00</td>
          </tr>
          <tr className="border-b">
            <td>
              Accounting &amp; inventory <span className="text-muted-foreground">3.4 h × $250</span>
            </td>
            <td className="text-right tabular-nums">$850.00</td>
          </tr>
          <tr>
            <td colSpan={2} className="pt-4! text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">
              Pass-through costs, billed at cost
            </td>
          </tr>
          <tr className="border-b">
            <td>Probate court filing fee</td>
            <td className="text-right tabular-nums">$375.00</td>
          </tr>
          <tr className="border-b">
            <td>Newspaper publication</td>
            <td className="text-right tabular-nums">$96.00</td>
          </tr>
          <tr className="font-semibold">
            <td className="pt-3!">Total</td>
            <td className="pt-3! text-right tabular-nums">$3,821.00</td>
          </tr>
        </tbody>
      </table>
    </MockWindow>
  );
}
