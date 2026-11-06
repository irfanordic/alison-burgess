import { Calendar, FileSpreadsheet, FolderOpen, Mail, Receipt, X } from "lucide-react";
import type { ReactNode } from "react";
import { cn } from "@/lib/utils";
import { Section, SectionHeading } from "./section";

/**
 * The problem, as a bento grid (layout from Magic UI's Bento Grid, via
 * shoogle.dev): four tiles of different widths, each with a small picture of
 * the pain, so the section reads at a glance instead of as four equal boxes.
 */
export function Problem() {
  return (
    <Section id="problem" tone="paper">
      <SectionHeading
        eyebrow="The problem"
        title={
          <>
            Solo practice shouldn&apos;t mean a filing cabinet and <em>six subscriptions.</em>
          </>
        }
        intro="General practice software is built for every kind of law at once. Yours has life-or-liberty clocks, court-appointed billing and clients who may be in a hospital bed."
      />

      <ul className="mt-16 grid gap-4 md:grid-cols-6">
        <BentoTile
          className="md:col-span-4"
          title="Four to six tools that don't talk"
          body="Folders, spreadsheets, email, a calendar, a billing app. Every case lives in pieces across all of them."
        >
          <ScatteredTools />
        </BentoTile>
        <BentoTile
          className="md:col-span-2"
          title="The same facts, typed again and again"
          body="Names, dates and docket numbers get retyped into every document, and every retype is a chance for a mistake."
        >
          <Retyping />
        </BentoTile>
        <BentoTile
          className="md:col-span-2"
          title="Deadlines counted on your fingers"
          body="Commitment hearings run on business days, and a holiday in the window changes everything. Miscount once and a client pays for it."
        >
          <FingerCount />
        </BentoTile>
        <BentoTile
          className="md:col-span-4"
          title="Hours that never reach an invoice"
          // TODO before launch: cite the source for this figure (PRD §1 says "industry data").
          body="Industry surveys suggest solo lawyers bill only about a fifth of the workday. The rest leaks away into admin and forgotten time."
        >
          <LeakyDay />
        </BentoTile>
      </ul>
    </Section>
  );
}

function BentoTile({ className, title, body, children }: { className?: string; title: string; body: string; children: ReactNode }) {
  return (
    <li
      className={cn(
        "reveal group relative flex flex-col overflow-hidden rounded-2xl bg-background",
        // Magic UI's layered shadow: a hairline, a contact shadow and a soft lift.
        "[box-shadow:0_0_0_1px_rgb(15_30_54/0.06),0_2px_4px_rgb(15_30_54/0.04),0_12px_24px_rgb(15_30_54/0.05)]",
        className,
      )}
    >
      <div
        aria-hidden
        className="relative flex h-48 items-center justify-center overflow-hidden border-b border-navy/5 bg-[radial-gradient(rgb(34_64_110/0.08)_1px,transparent_1px)] bg-size-[16px_16px] transition-transform duration-500 group-hover:scale-[1.02]"
      >
        {children}
      </div>
      <div className="p-6">
        <h3 className="font-serif text-xl font-medium tracking-[-0.01em]">{title}</h3>
        <p className="mt-2 text-sm text-muted-foreground">{body}</p>
      </div>
    </li>
  );
}

const tools = [
  { icon: FolderOpen, label: "Folders", rotate: "-rotate-6", y: "translate-y-3" },
  { icon: FileSpreadsheet, label: "Spreadsheet", rotate: "rotate-3", y: "-translate-y-4" },
  { icon: Mail, label: "Email", rotate: "-rotate-2", y: "translate-y-5" },
  { icon: Calendar, label: "Calendar", rotate: "rotate-6", y: "-translate-y-2" },
  { icon: Receipt, label: "Billing app", rotate: "-rotate-3", y: "translate-y-2" },
];

function ScatteredTools() {
  return (
    <div className="flex items-center gap-1 sm:gap-2">
      {tools.map(({ icon: Icon, label, rotate, y }, i) => (
        <div key={label} className="flex items-center gap-1 sm:gap-2">
          <div className={cn("flex flex-col items-center gap-1.5 rounded-xl border bg-white px-2.5 py-3 shadow-sm sm:px-4", rotate, y)}>
            <Icon className="size-5 text-navy" />
            <span className="text-[10px] font-medium whitespace-nowrap text-muted-foreground sm:text-xs">{label}</span>
          </div>
          {i < tools.length - 1 && (
            <span className="hidden items-center sm:flex">
              <span className="w-3 border-t border-dashed border-navy/30" />
              <X className="size-3 text-red-400" />
              <span className="w-3 border-t border-dashed border-navy/30" />
            </span>
          )}
        </div>
      ))}
    </div>
  );
}

function Retyping() {
  return (
    <div className="relative h-32 w-52">
      {["Daniel Rivera", "Daniel Rivera", "Danial Rivera"].map((name, i) => (
        <div
          key={i}
          className="absolute flex w-48 items-baseline gap-2 rounded-lg border bg-white px-3 py-2 shadow-sm"
          style={{ top: i * 38, left: i * 8, zIndex: i }}
        >
          <span className="text-[9px] tracking-wide text-muted-foreground uppercase">Client</span>
          <span
            className={cn(
              "text-sm font-medium",
              i === 2 && "text-red-700 underline decoration-red-400 decoration-wavy underline-offset-4",
            )}
          >
            {name}
          </span>
        </div>
      ))}
    </div>
  );
}

const week = [
  { d: "Mon", n: "9" },
  { d: "Tue", n: "10" },
  { d: "Wed", n: "11", holiday: true },
  { d: "Thu", n: "12" },
  { d: "Fri", n: "13" },
];

function FingerCount() {
  return (
    <div className="text-center">
      <div className="flex gap-1.5">
        {week.map((day) => (
          <div
            key={day.n}
            className={cn(
              "flex w-10 flex-col items-center rounded-md border bg-white py-1.5 text-xs shadow-xs",
              day.holiday && "border-amber-300 bg-amber-50 text-amber-800 line-through",
            )}
          >
            <span className="text-[10px] text-muted-foreground">{day.d}</span>
            <span className="font-semibold">{day.n}</span>
          </div>
        ))}
      </div>
      <p className="mt-3 font-serif text-lg text-navy italic">four days, or five?</p>
    </div>
  );
}

function LeakyDay() {
  return (
    <div className="w-full max-w-md px-6">
      <div className="flex justify-between text-[11px] text-muted-foreground">
        <span>9 am</span>
        <span>5 pm</span>
      </div>
      <div className="mt-1.5 flex h-9 overflow-hidden rounded-lg border bg-white shadow-xs">
        <div className="flex w-1/5 items-center justify-center bg-navy text-[11px] font-medium text-white">Billed</div>
        <div className="flex flex-1 items-center justify-center bg-[repeating-linear-gradient(135deg,transparent_0_6px,rgb(184_146_90/0.25)_6px_7px)] text-[11px] text-brass-ink">
          Email · admin · forgotten time
        </div>
      </div>
      <p className="mt-3 text-center font-serif text-lg text-navy italic">about a fifth of the day</p>
    </div>
  );
}
