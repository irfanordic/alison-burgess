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
    body: "When time lives in notes and calendars, it takes extra work to piece together an invoice."
  },
];

export function Problem() {
  return (
    <Section id="problem" tone="plain">
      <div className="grid gap-10 lg:grid-cols-[.85fr_1.15fr] lg:gap-20">
        <SectionHeading
          align="left"
          title="One case can live in too many places."
          intro="When case details are spread across inboxes, folders and spreadsheets, even routine work takes extra steps."
        />
        <ul className="grid gap-x-8 sm:grid-cols-2">
          {pains.map(({ icon: Icon, title, body }) => (
            <li key={title} className="border-t py-5">
              <Icon className="size-6 text-navy" aria-hidden />
              <h3 className="mt-4 font-medium">{title}</h3>
              <p className="mt-2 text-sm text-muted-foreground">{body}</p>
            </li>
          ))}
        </ul>
      </div>
    </Section>
  );
}
