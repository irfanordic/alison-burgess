import { Check, CircleDollarSign, Clock, FileCheck2, UserCheck } from "lucide-react";
import type { ReactNode } from "react";
import { Timeline } from "@/components/magicui/timeline";
import { Section, SectionHeading } from "./section";

/** Steps as an Aceternity Timeline (via shoogle.dev). Every name is fictional. */
const steps = [
  {
    title: "Check for conflicts, open the matter",
    body: "Add the client, run the conflict check, record your decision and open the matter with its people and roles. Aim: under three minutes.",
    snippet: (
      <Snippet icon={<UserCheck className="size-4 text-emerald-600" />} title="Conflict check · Theresa Okafor">
        <Row label="Exact matches" value="None" />
        <Row label="Near matches" value="T. Okafor (2019), reviewed" />
        <Row label="Decision" value="Cleared by you, Nov 12" strong />
      </Snippet>
    ),
  },
  {
    title: "Let the rules count the days",
    body: "Enter the trigger date, such as the petition filing. Deadlines appear with their source, and you confirm each one. Reminders take it from there.",
    snippet: (
      <Snippet icon={<Clock className="size-4 text-navy" />} title="Petition filed · Mon, Nov 9">
        <Row label="Hearing must begin" value="Tue, Nov 17" strong />
        <Row label="Skipped" value="Weekend, Veterans Day" />
        <Row label="Source" value="G.L. c.123 §7(c)" />
      </Snippet>
    ),
  },
  {
    title: "Track time, then get paid",
    body: "Run the timer as you work. Turn unbilled time, costs or a flat fee into an invoice PDF, record payments and see who still owes what.",
    snippet: (
      <Snippet icon={<CircleDollarSign className="size-4 text-brass-ink" />} title="INV-0014 · Estate of Ruth Calloway">
        <Row label="Flat fee + 3.4 h" value="$3,350.00" />
        <Row label="Court costs at cost" value="$471.00" />
        <Row label="Status" value="Sent as PDF" strong />
      </Snippet>
    ),
  },
];

export function HowItWorks() {
  return (
    <Section id="how-it-works" tone="paper">
      <SectionHeading
        eyebrow="How it works"
        title={
          <>
            From first call to <em>final invoice.</em>
          </>
        }
      />
      <div className="mx-auto mt-12 max-w-5xl">
        <Timeline
          steps={steps.map((step) => ({
            title: step.title,
            content: (
              <div className="space-y-6 pb-4">
                <p className="max-w-lg text-lg text-muted-foreground">{step.body}</p>
                {step.snippet}
              </div>
            ),
          }))}
        />
        <p className="mt-16 flex items-center justify-center gap-2 text-sm text-muted-foreground">
          <FileCheck2 className="size-4 text-brass-ink" aria-hidden />
          Every step leaves a record in the audit log.
        </p>
      </div>
    </Section>
  );
}

function Snippet({ icon, title, children }: { icon: ReactNode; title: string; children: ReactNode }) {
  return (
    <div aria-hidden className="max-w-md rounded-2xl border bg-white p-4 shadow-[0_16px_40px_-20px_rgb(15_30_54/0.3)]">
      <p className="flex items-center gap-2 border-b pb-3 text-sm font-medium">
        {icon}
        {title}
      </p>
      <dl className="mt-3 space-y-2 text-sm">{children}</dl>
    </div>
  );
}

function Row({ label, value, strong = false }: { label: string; value: string; strong?: boolean }) {
  return (
    <div className="flex items-center justify-between gap-4">
      <dt className="text-muted-foreground">{label}</dt>
      <dd className={strong ? "flex items-center gap-1.5 font-medium" : ""}>
        {strong && <Check className="size-3.5 text-emerald-600" />}
        {value}
      </dd>
    </div>
  );
}
