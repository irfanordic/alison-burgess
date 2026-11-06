import { X } from "lucide-react";
import type { ReactNode } from "react";
import { NumberTicker } from "@/components/magicui/number-ticker";
import { Section, SectionHeading } from "./section";

// Targets from docs/PRD.md §3 and §12. Labelled as goals, not results:
// we only claim results once the pilot has measured them.
const goals: { value: ReactNode; label: string }[] = [
  {
    value: (
      <>
        &lt;&nbsp;<NumberTicker value={3} from={9} />
        <span className="text-2xl"> min</span>
      </>
    ),
    label: "to open a new matter, people and first deadline included",
  },
  {
    value: (
      <>
        &lt;&nbsp;<NumberTicker value={2} from={9} delay={0.15} />
        <span className="text-2xl"> min</span>
      </>
    ),
    label: "to turn logged time or a flat fee into an invoice",
  },
  { value: "Same day", label: "time captured while the work is fresh, from any device" },
  {
    value: <NumberTicker value={0} from={12} delay={0.3} />,
    label: "missed deadlines from the rules engine: our pilot target",
  },
];

// From docs/PRD.md §4 (Non-Goals). Saying what we don't do builds trust with a careful audience.
const notYet = [
  { title: "No AI drafting or research", body: "We're building trust in the core first, with ABA Formal Opinion 512 in mind." },
  { title: "No holding client money", body: "Payments are recorded, but trust (IOLTA) accounting needs expert review before we touch it." },
  { title: "No court e-filing", body: "You keep filing directly with the court, the way you do today." },
];

/** Stats with Magic UI's Number Ticker (via shoogle.dev). */
export function DesignGoals() {
  return (
    <Section id="goals" tone="paper">
      <SectionHeading
        eyebrow="What we design for"
        title={
          <>
            Measured in minutes saved, <em>not features shipped.</em>
          </>
        }
        intro="Alison Burgess is being built alongside a practicing Massachusetts solo lawyer. These are the targets every screen is held to."
      />

      <dl className="reveal mt-16 grid overflow-hidden rounded-3xl border border-navy/10 bg-white sm:grid-cols-2 lg:grid-cols-4">
        {goals.map((goal) => (
          <div
            key={goal.label}
            className="flex flex-col-reverse gap-2 border-navy/10 p-8 not-first:border-t sm:nth-2:border-t-0 sm:nth-[odd]:border-r lg:not-first:border-t-0 lg:not-last:border-r"
          >
            <dt className="text-sm text-muted-foreground">{goal.label}</dt>
            <dd className="font-serif text-5xl font-medium tracking-[-0.02em] text-navy">
              {goal.value}
            </dd>
          </div>
        ))}
      </dl>
      <p className="mt-4 text-center text-xs text-muted-foreground">Design targets, not measured results. We&apos;ll publish real numbers after the pilot.</p>

      <div className="reveal mt-16 rounded-3xl border border-dashed border-navy/20 p-8 md:p-10">
        <h3 className="font-serif text-2xl font-medium tracking-[-0.01em]">
          What we <em className="font-normal text-brass-ink italic">deliberately</em> leave out, for now
        </h3>
        <ul className="mt-8 grid gap-8 md:grid-cols-3">
          {notYet.map((item) => (
            <li key={item.title} className="flex gap-3">
              <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-navy/5">
                <X className="size-3.5 text-navy" aria-hidden />
              </span>
              <div>
                <p className="font-medium">{item.title}</p>
                <p className="mt-1 text-sm text-muted-foreground">{item.body}</p>
              </div>
            </li>
          ))}
        </ul>
      </div>
    </Section>
  );
}
