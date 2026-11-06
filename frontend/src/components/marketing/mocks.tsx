import {
  Briefcase,
  CalendarDays,
  Check,
  Columns3,
  GripVertical,
  LayoutDashboard,
  Pin,
  Receipt,
  Timer,
} from "lucide-react";
import Image from "next/image";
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

function MockWindow({
  title,
  label,
  className,
  bodyClassName,
  children,
}: {
  title: string;
  label: string;
  className?: string;
  bodyClassName?: string;
  children: ReactNode;
}) {
  return (
    // role="img" + aria-label: screen readers hear one sentence instead of every fake row.
    <figure
      role="img"
      aria-label={label}
      className={cn(
        "overflow-hidden rounded-xl border bg-card shadow-[0_1px_0_rgb(255_255_255/0.6)_inset,0_24px_48px_-24px_rgb(15_30_54/0.25)]",
        className,
      )}
    >
      <div className="flex items-center gap-2 border-b bg-paper/70 px-4 py-2.5">
        <span className="size-2.5 rounded-full bg-[#e5ddd0]" />
        <span className="size-2.5 rounded-full bg-[#e5ddd0]" />
        <span className="size-2.5 rounded-full bg-[#e5ddd0]" />
        <span className="ml-3 truncate text-xs text-muted-foreground">{title}</span>
      </div>
      <div className={cn("p-4 sm:p-5", bodyClassName)}>{children}</div>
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

const sidebar = [
  { icon: LayoutDashboard, label: "Dashboard", active: true },
  { icon: Briefcase, label: "Matters" },
  { icon: Columns3, label: "Pipeline" },
  { icon: CalendarDays, label: "Calendar" },
  { icon: Timer, label: "Time" },
  { icon: Receipt, label: "Billing" },
];

/** The hero picture: the whole app window, sidebar included. */
export function AppMock() {
  return (
    <MockWindow
      title="Dashboard · Hollis Law Office"
      label="The Alison Burgess dashboard: a pinned commitment hearing deadline, today's tasks, the next seven days, a running timer and this week's unbilled time."
      bodyClassName="p-0 sm:p-0"
    >
      <div className="grid text-left md:grid-cols-[190px_1fr] lg:grid-cols-[190px_1fr_230px]">
        <nav className="hidden border-r bg-paper/60 p-3 md:block" aria-hidden>
          <p className="flex items-center gap-2 px-2 pt-1 pb-4">
            <Image src="/brand/alison-burgess-mark.svg" alt="" width={18} height={18} />
            <span className="font-serif text-sm font-semibold">Hollis Law Office</span>
          </p>
          <ul className="space-y-0.5 text-[13px]">
            {sidebar.map(({ icon: Icon, label, active }) => (
              <li
                key={label}
                className={cn(
                  "flex items-center gap-2.5 rounded-md px-2 py-1.5 text-muted-foreground",
                  active && "bg-white font-medium text-foreground shadow-xs ring-1 ring-black/5",
                )}
              >
                <Icon className="size-3.5" />
                {label}
              </li>
            ))}
          </ul>
        </nav>

        <div className="p-4 sm:p-6">
          <div className="mb-5 flex items-center justify-between gap-3">
            <div>
              <p className="text-xs text-muted-foreground">Thursday, November 12</p>
              <p className="font-serif text-xl font-medium">Good morning, Dana</p>
            </div>
            <span className="flex items-center gap-1.5 rounded-full bg-navy px-2.5 py-1 text-[11px] font-medium text-white lg:hidden">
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
                      "flex items-center justify-between gap-3 rounded-lg border bg-card px-3 py-2.5",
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
        </div>

        <aside className="hidden space-y-4 border-l bg-paper/40 p-4 lg:block" aria-hidden>
          <div className="rounded-lg bg-navy-deep p-3.5 text-white">
            <p className="flex items-center gap-1.5 text-[11px] tracking-wide text-white/70 uppercase">
              <span className="size-1.5 animate-pulse rounded-full bg-brass motion-reduce:animate-none" />
              Timer running
            </p>
            <p className="mt-1 font-mono text-2xl tabular-nums">0:24:16</p>
            <p className="mt-0.5 truncate text-xs text-white/70">Estate of Ruth Calloway</p>
          </div>
          <div className="rounded-lg border bg-card p-3.5">
            <p className="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">Unbilled this week</p>
            <p className="mt-1 font-serif text-2xl font-medium tabular-nums">$1,860</p>
            <div className="mt-3 flex h-12 items-end gap-1.5">
              {[40, 65, 30, 85, 55].map((h, i) => (
                <span key={i} className="flex-1 rounded-sm bg-navy/15 last:bg-navy" style={{ height: `${h}%` }} />
              ))}
            </div>
            <p className="mt-1.5 flex justify-between text-[10px] text-muted-foreground">
              <span>Mon</span>
              <span>Fri</span>
            </p>
          </div>
          <div className="rounded-lg border bg-card p-3.5">
            <p className="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">Conflict check</p>
            <p className="mt-1.5 flex items-center gap-1.5 text-sm font-medium">
              <Check className="size-3.5 text-emerald-600" />
              No conflicts
            </p>
            <p className="mt-0.5 text-xs text-muted-foreground">2 near matches reviewed</p>
          </div>
        </aside>
      </div>
    </MockWindow>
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
