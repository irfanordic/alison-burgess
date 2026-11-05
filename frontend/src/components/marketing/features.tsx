import {
  Calendar,
  Check,
  FileText,
  History,
  Mail,
  Search,
  Timer,
  UserCheck,
  Users,
} from "lucide-react";
import type { ReactNode } from "react";
import { cn } from "@/lib/utils";
import { DeadlineMock, InvoiceMock, PipelineMock } from "./mocks";
import { Section, SectionHeading } from "./section";

/**
 * Only list what the app really does today (P0 in docs/PRD.md). P1 ideas like
 * intake forms or online payments stay off the page until they ship.
 */
const spotlights: { eyebrow: string; title: string; body: string; points: string[]; visual: ReactNode }[] = [
  {
    eyebrow: "Deadlines",
    title: "Court deadlines that count themselves",
    body: "Enter the petition filing date. Alison Burgess counts the business days, skips weekends and Massachusetts legal holidays, and shows you exactly how it got there.",
    points: [
      "Every deadline shows its rule, its source and the dates it used",
      "Nothing is final until you confirm it, so you stay in control",
      "Change a hearing date and dependent deadlines recalculate",
      "Reminders by email and in the app: 7 days, 1 day and the day of",
    ],
    visual: <DeadlineMock />,
  },
  {
    eyebrow: "Pipelines",
    title: "A board that works like your folders",
    body: "Each practice area gets its own stages. Drag a matter to the next column the way you'd move a file between folders, or switch to a plain list when you prefer.",
    points: [
      "Default stages for estate planning, probate, guardianship and commitment",
      "Rename, add or reorder stages to match how you work",
      "Every move is recorded: who moved it, and when",
    ],
    visual: <PipelineMock />,
  },
  {
    eyebrow: "Time & billing",
    title: "Billing that matches how you actually charge",
    body: "Flat fees, hourly work, both on the same matter, court-appointed cases and pro bono. Turn unbilled time into an invoice in a couple of minutes.",
    points: [
      "Flat fee plus hourly add-ons on one invoice",
      "Court filing and publication fees listed as pass-through costs",
      "Sliding-scale rate tiers, without storing anyone's income",
      "Pro bono time is tracked and reported, but can never be billed",
    ],
    visual: <InvoiceMock />,
  },
];

const moreFeatures = [
  { icon: UserCheck, title: "Conflict checks", body: "Every new person is checked against past contacts and matters, including near matches like Dan and Daniel Rivera." },
  { icon: Users, title: "One page per matter", body: "People and their roles, deadlines, tasks, documents, emails, time and invoices, all in one place." },
  { icon: Timer, title: "One-click timer", body: "Start it on any matter. It survives a refresh and follows you from laptop to phone." },
  { icon: FileText, title: "Documents", body: "Encrypted storage, version history, and a note of where the signed original is kept." },
  { icon: Mail, title: "Gmail filing", body: "Connect Gmail and file client emails and attachments straight to the matter." },
  { icon: Calendar, title: "Calendar", body: "Deadlines, hearings and meetings on one month or week view." },
  { icon: Search, title: "Search everything", body: "Find any contact, matter, docket number, document or task from one search box." },
  { icon: History, title: "Audit log", body: "A permanent record of who viewed or changed sensitive records, and when." },
];

export function Features() {
  return (
    <Section id="features">
      <SectionHeading
        eyebrow="Features"
        title="Everything a matter needs, in one place."
        intro="Built around the work you do every week, not around every practice area at once."
      />

      <div className="mt-16 space-y-20 md:mt-20 md:space-y-28">
        {spotlights.map((s, i) => (
          <div key={s.title} className="grid items-center gap-10 lg:grid-cols-2 lg:gap-16">
            {/* Alternate sides on large screens so the page doesn't feel like a list. */}
            <div className={cn("space-y-5", i % 2 === 1 && "lg:order-2")}>
              <p className="text-sm font-semibold tracking-wide text-brand uppercase">{s.eyebrow}</p>
              <h3 className="font-serif text-2xl font-semibold tracking-[-0.01em] md:text-3xl">{s.title}</h3>
              <p className="text-muted-foreground">{s.body}</p>
              <ul className="space-y-2.5">
                {s.points.map((point) => (
                  <li key={point} className="flex gap-2.5 text-sm">
                    <Check className="mt-0.5 size-4 shrink-0 text-emerald-600" aria-hidden />
                    {point}
                  </li>
                ))}
              </ul>
            </div>
            <div>{s.visual}</div>
          </div>
        ))}
      </div>

      <div className="mt-24 md:mt-32">
        <h3 className="text-center font-serif text-2xl font-semibold tracking-[-0.01em]">And the everyday essentials</h3>
        <ul className="mt-10 grid gap-x-8 gap-y-10 sm:grid-cols-2 lg:grid-cols-4">
          {moreFeatures.map(({ icon: Icon, title, body }) => (
            <li key={title}>
              <span className="flex size-10 items-center justify-center rounded-lg bg-navy/5 text-navy">
                <Icon className="size-5" aria-hidden />
              </span>
              <h4 className="mt-4 font-medium">{title}</h4>
              <p className="mt-1.5 text-sm text-muted-foreground">{body}</p>
            </li>
          ))}
        </ul>
      </div>
    </Section>
  );
}
