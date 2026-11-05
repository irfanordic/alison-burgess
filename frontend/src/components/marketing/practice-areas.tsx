import { ChevronRight, Gavel, HeartHandshake, Landmark, ScrollText } from "lucide-react";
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

export function PracticeAreas() {
  return (
    <Section id="practice-areas">
      <SectionHeading
        eyebrow="Practice areas"
        title="Made for four kinds of law, not forty."
        intro="Each area comes with its own pipeline stages, ready on day one. Need another, like landlord–tenant? Add a custom area."
      />
      <ul className="mt-14 grid gap-5 md:grid-cols-2">
        {areas.map(({ icon: Icon, name, body, stages }) => (
          <li key={name} className="flex flex-col rounded-xl border p-7">
            <div className="flex items-center gap-3">
              <span className="flex size-10 items-center justify-center rounded-lg bg-navy text-white">
                <Icon className="size-5" aria-hidden />
              </span>
              <h3 className="font-serif text-xl font-semibold tracking-[-0.01em]">{name}</h3>
            </div>
            <p className="mt-4 text-sm text-muted-foreground">{body}</p>
            <ol aria-label={`${name} stages`} className="mt-6 flex flex-wrap items-center gap-y-2 text-xs">
              {stages.map((stage, i) => (
                <li key={stage} className="flex items-center">
                  <span className="rounded-full bg-muted px-2.5 py-1 font-medium">{stage}</span>
                  {i < stages.length - 1 && <ChevronRight className="mx-0.5 size-3.5 text-muted-foreground" aria-hidden />}
                </li>
              ))}
            </ol>
          </li>
        ))}
      </ul>
    </Section>
  );
}
