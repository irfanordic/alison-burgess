import { X } from "lucide-react";
import { Section, SectionHeading } from "./section";

// Targets from docs/PRD.md §3 and §12. Labelled as goals, not results:
// we only claim results once the pilot has measured them.
const goals = [
  { value: "< 3 min", label: "to open a new matter, people and first deadline included" },
  { value: "< 2 min", label: "to turn logged time or a flat fee into an invoice" },
  { value: "Same day", label: "time captured while the work is fresh, from any device" },
  { value: "Zero", label: "missed deadlines from the rules engine: our pilot target" },
];

// From docs/PRD.md §4 (Non-Goals). Saying what we don't do builds trust with a careful audience.
const notYet = [
  { title: "No AI drafting or research", body: "We're building trust in the core first, with ABA Formal Opinion 512 in mind." },
  { title: "No holding client money", body: "Payments are recorded, but trust (IOLTA) accounting needs expert review before we touch it." },
  { title: "No court e-filing", body: "You keep filing directly with the court, the way you do today." },
];

export function DesignGoals() {
  return (
    <Section id="goals">
      <div className="grid gap-16 lg:grid-cols-[1.3fr_1fr] lg:gap-20">
        <div>
          <SectionHeading
            align="left"
            eyebrow="What we design for"
            title="Measured in minutes saved, not features shipped."
            intro="Alison Burgess is being built alongside a practicing Massachusetts solo lawyer. These are the targets every screen is held to."
          />
          <dl className="mt-10 grid gap-6 sm:grid-cols-2">
            {goals.map((goal) => (
              <div key={goal.value} className="border-l-2 border-navy pl-5">
                <dt className="font-serif text-3xl font-semibold tracking-[-0.01em] text-navy">{goal.value}</dt>
                <dd className="mt-1 text-sm text-muted-foreground">{goal.label}</dd>
              </div>
            ))}
          </dl>
        </div>

        <div className="self-start rounded-xl border bg-muted/50 p-7">
          <h3 className="font-serif text-xl font-semibold tracking-[-0.01em]">What we deliberately leave out, for now</h3>
          <ul className="mt-6 space-y-5">
            {notYet.map((item) => (
              <li key={item.title} className="flex gap-3">
                <X className="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden />
                <div>
                  <p className="text-sm font-medium">{item.title}</p>
                  <p className="mt-0.5 text-sm text-muted-foreground">{item.body}</p>
                </div>
              </li>
            ))}
          </ul>
        </div>
      </div>
    </Section>
  );
}
