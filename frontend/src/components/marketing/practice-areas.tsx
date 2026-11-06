import { Gavel, HeartHandshake, Landmark, ScrollText } from "lucide-react";
import { MagicCard } from "@/components/magicui/magic-card";
import { Section, SectionHeading } from "./section";

// Stages are the defaults from docs/PRD.md F3. Keep the two in sync.
const areas = [
  {
    icon: ScrollText,
    name: "Estate planning",
    body: "Flat-fee plans from first consultation to funding, with a note of where each signed original is kept.",
    stages: ["Consultation", "Engaged", "Intake", "Drafting", "Client review", "Signing", "Funding", "Closed"],
  },
  {
    icon: Landmark,
    name: "Probate",
    body: "Voluntary, informal or formal. A flat fee plus hourly accounting on one invoice, with court costs passed through.",
    stages: ["Intake", "Appointment", "Accounting", "Litigation", "Closed"],
  },
  {
    icon: HeartHandshake,
    name: "Guardianship defense",
    body: "Respondent-side work, often court-appointed. Track the guardian's due dates without them landing on your own to-do list.",
    stages: ["Assigned", "Investigation", "Hearing", "Post-decree", "Closed"],
  },
  {
    icon: Gavel,
    name: "Mental-health defense",
    body: "Commitment deadlines computed in business days and pinned to the top of your dashboard, every single day.",
    stages: ["Assigned", "Client meeting", "Hearing", "Closed"],
  },
];

/** Four Magic UI Magic Cards (via shoogle.dev), each with its stage track. */
export function PracticeAreas() {
  return (
    <Section id="practice-areas">
      <SectionHeading
        eyebrow="Practice areas"
        title={
          <>
            Made for four kinds of law, <em>not forty.</em>
          </>
        }
        intro="Each area comes with its own pipeline stages, ready on day one. Need another, like landlord–tenant? Add a custom area."
      />
      <ul className="mt-16 grid gap-4 md:grid-cols-2">
        {areas.map(({ icon: Icon, name, body, stages }, i) => (
          <li key={name} className="reveal rounded-3xl">
            <MagicCard className="h-full rounded-3xl" gradientSize={320}>
              <div className="flex h-full flex-col p-7 sm:p-8">
                <div className="flex items-start justify-between gap-4">
                  <span className="flex size-12 items-center justify-center rounded-2xl bg-navy text-white shadow-[inset_0_1px_0_rgb(255_255_255/0.2)]">
                    <Icon className="size-6" aria-hidden />
                  </span>
                  <span aria-hidden className="font-serif text-5xl leading-none font-medium text-navy/10">
                    {String(i + 1).padStart(2, "0")}
                  </span>
                </div>
                <h3 className="mt-6 font-serif text-2xl font-medium tracking-[-0.01em]">{name}</h3>
                <p className="mt-2 text-muted-foreground">{body}</p>
                <ol aria-label={`${name} stages`} className="mt-auto flex flex-wrap gap-y-3 pt-8 text-xs">
                  {stages.map((stage, si) => (
                    <li key={stage} className="flex items-center">
                      <span className="flex items-center gap-1.5 rounded-full border border-navy/10 bg-paper py-1 pr-2.5 pl-1.5 font-medium">
                        <span
                          aria-hidden
                          className={si === stages.length - 1 ? "size-1.5 rounded-full bg-navy" : "size-1.5 rounded-full bg-brass"}
                        />
                        {stage}
                      </span>
                      {si < stages.length - 1 && <span aria-hidden className="w-3 border-t border-navy/20" />}
                    </li>
                  ))}
                </ol>
              </div>
            </MagicCard>
          </li>
        ))}
      </ul>
    </Section>
  );
}
