import { CalendarClock, Copy, FolderOpen, Hourglass } from "lucide-react";
import { Section, SectionHeading } from "./section";

const pains = [
  {
    icon: FolderOpen,
    title: "Four to six tools that don't talk",
    body: "Folders, spreadsheets, email, a calendar, a billing app. Every case lives in pieces across all of them.",
  },
  {
    icon: Copy,
    title: "The same facts, typed again and again",
    body: "Names, dates and docket numbers get retyped into every document, and every retype is a chance for a mistake.",
  },
  {
    icon: CalendarClock,
    title: "Deadlines counted on your fingers",
    body: "Commitment hearings run on business days, and a holiday in the window changes everything. Miscount once and a client pays for it.",
  },
  {
    icon: Hourglass,
    title: "Hours that never reach an invoice",
    // TODO before launch: cite the source for this figure (PRD §1 says "industry data").
    body: "Industry surveys suggest solo lawyers bill only about a fifth of the workday. The rest leaks away into admin and forgotten time.",
  },
];

export function Problem() {
  return (
    <Section id="problem" tone="muted">
      <SectionHeading
        eyebrow="The problem"
        title="Solo practice shouldn't mean a filing cabinet and six subscriptions."
        intro="General practice software is built for every kind of law at once. Yours has life-or-liberty clocks, court-appointed billing and clients who may be in a hospital bed."
      />
      <ul className="mt-14 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
        {pains.map(({ icon: Icon, title, body }) => (
          <li key={title} className="rounded-xl border bg-background p-6">
            <Icon className="size-6 text-navy" aria-hidden />
            <h3 className="mt-4 font-medium">{title}</h3>
            <p className="mt-2 text-sm text-muted-foreground">{body}</p>
          </li>
        ))}
      </ul>
    </Section>
  );
}
