import { Tabs } from "@base-ui/react/tabs";
import {
  Calendar,
  CalendarClock,
  Check,
  Columns3,
  FileText,
  History,
  Mail,
  Receipt,
  Search,
  Timer,
  UserCheck,
  Users,
} from "lucide-react";
import type { ReactNode } from "react";
import { MagicCard } from "@/components/magicui/magic-card";
import { DeadlineMock, InvoiceMock, PipelineMock } from "./mocks";
import { Section, SectionHeading } from "./section";

/**
 * Only list what the app really does today (P0 in docs/PRD.md). P1 ideas like
 * intake forms or online payments stay off the page until they ship.
 *
 * Blocks via shoogle.dev: a "feature tabs" showcase (built on Base UI Tabs, so
 * arrow keys and screen readers work) and Magic UI's Magic Card for the grid.
 */
const spotlights: {
  id: string;
  icon: typeof CalendarClock;
  eyebrow: string;
  title: string;
  body: string;
  points: string[];
  visual: ReactNode;
}[] = [
  {
    id: "deadlines",
    icon: CalendarClock,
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
    id: "pipelines",
    icon: Columns3,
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
    id: "billing",
    icon: Receipt,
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
        title={
          <>
            Everything a matter needs, <em>in one place.</em>
          </>
        }
        intro="Built around the work you do every week, not around every practice area at once."
      />

      <Tabs.Root
        defaultValue="deadlines"
        orientation="vertical"
        className="reveal mt-16 grid items-start gap-6 lg:grid-cols-[minmax(0,5fr)_minmax(0,8fr)] lg:gap-10"
      >
        <Tabs.List aria-label="Feature spotlights" className="flex flex-col gap-2">
          {spotlights.map(({ id, icon: Icon, eyebrow, title }) => (
            <Tabs.Tab
              key={id}
              value={id}
              className="group relative flex items-start gap-4 rounded-2xl border border-transparent p-5 text-left transition-all outline-none hover:bg-paper/70 focus-visible:ring-3 focus-visible:ring-brass/50 data-active:border-navy/10 data-active:bg-white data-active:shadow-[0_12px_32px_-12px_rgb(15_30_54/0.25)]"
            >
              {/* The brass bar marks the open tab, like a ribbon bookmark. */}
              <span
                aria-hidden
                className="absolute inset-y-5 left-0 w-0.5 rounded-full bg-brass opacity-0 transition-opacity group-data-active:opacity-100"
              />
              <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-paper text-navy transition-colors group-data-active:bg-navy group-data-active:text-white">
                <Icon className="size-5" aria-hidden />
              </span>
              <span>
                <span className="block text-xs font-semibold tracking-[0.14em] text-brass-ink uppercase">{eyebrow}</span>
                <span className="mt-1 block font-serif text-xl leading-snug font-medium tracking-[-0.01em]">{title}</span>
              </span>
            </Tabs.Tab>
          ))}
        </Tabs.List>

        {spotlights.map((s) => (
          <Tabs.Panel
            key={s.id}
            value={s.id}
            className="animate-in rounded-3xl bg-paper p-3 duration-500 outline-none fade-in slide-in-from-bottom-2 focus-visible:ring-3 focus-visible:ring-brass/50 sm:p-6"
          >
            <div className="relative overflow-hidden rounded-2xl bg-[radial-gradient(rgb(34_64_110/0.08)_1px,transparent_1px)] bg-size-[16px_16px] p-3 sm:p-6">
              {s.visual}
            </div>
            <div className="px-3 pt-6 pb-3 sm:px-2">
              <p className="text-muted-foreground">{s.body}</p>
              <ul className="mt-5 grid gap-3 sm:grid-cols-2">
                {s.points.map((point) => (
                  <li key={point} className="flex gap-2.5 text-sm">
                    <Check className="mt-0.5 size-4 shrink-0 text-brass-ink" aria-hidden />
                    {point}
                  </li>
                ))}
              </ul>
            </div>
          </Tabs.Panel>
        ))}
      </Tabs.Root>

      <div className="mt-28 md:mt-36">
        <h3 className="reveal text-center font-serif text-3xl font-medium tracking-[-0.02em]">
          And the <em className="font-normal text-brass-ink italic">everyday</em> essentials
        </h3>
        <ul className="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {moreFeatures.map(({ icon: Icon, title, body }) => (
            <li key={title} className="reveal rounded-2xl">
              <MagicCard className="h-full rounded-2xl">
                <div className="p-6">
                  <span className="flex size-10 items-center justify-center rounded-xl bg-paper text-navy ring-1 ring-navy/5">
                    <Icon className="size-5" aria-hidden />
                  </span>
                  <h4 className="mt-5 font-medium">{title}</h4>
                  <p className="mt-1.5 text-sm text-muted-foreground">{body}</p>
                </div>
              </MagicCard>
            </li>
          ))}
        </ul>
      </div>
    </Section>
  );
}
