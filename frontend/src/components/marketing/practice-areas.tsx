import Image from "next/image";
import { ChevronRight, Gavel, HeartHandshake, Landmark, ScrollText } from "lucide-react";
import { Section } from "./section";

// Stages are the defaults from docs/PRD.md F3. Keep the two in sync.
const areas = [
  {
    icon: ScrollText,
    name: "Estate planning",
    sky: "dawn",
    body: "Flat-fee plans from first consultation to funding, with a note of where each signed original is kept.",
    stages: ["Consultation", "Engaged", "Intake", "Drafting", "Client review", "Signing", "Funding", "Closed"],
  },
  {
    icon: Landmark,
    name: "Probate",
    sky: "daylight",
    body: "Voluntary, informal or formal. A flat fee plus hourly accounting on one invoice, with court costs passed through.",
    stages: ["Intake", "Appointment", "Accounting", "Litigation", "Closed"],
  },
  {
    icon: HeartHandshake,
    name: "Guardianship defense",
    sky: "dusk",
    body: "Respondent-side work, often court-appointed. Track the guardian's due dates without them landing on your own to-do list.",
    stages: ["Assigned", "Investigation", "Hearing", "Post-decree", "Closed"],
  },
  {
    icon: Gavel,
    name: "Mental-health defense",
    sky: "night",
    body: "Commitment deadlines computed in business days and pinned to the top of your dashboard, every single day.",
    stages: ["Assigned", "Client meeting", "Hearing", "Closed"],
  },
];

export function PracticeAreas() {
  return (
    <Section id="practice-areas">
      <div className="grid items-end gap-4 md:grid-cols-2 md:gap-8">
        <h2 className="max-w-lg font-serif text-4xl leading-[1.03] font-medium tracking-[-0.04em] text-balance sm:text-5xl lg:text-6xl">
          Built for the cases you take.
        </h2>
        <p className="max-w-md text-lg text-pretty text-muted-foreground md:justify-self-end">
          Each area comes with its own pipeline stages, ready on day one. Need another, like landlord–tenant? Add a custom area.
        </p>
      </div>
      <ul role="list" className="mt-9 grid gap-x-4 gap-y-10 sm:grid-cols-2 lg:mt-12 lg:grid-cols-4">
        {areas.map(({ icon: Icon, name, sky, body, stages }) => (
          <li key={name} className="min-w-0 lg:even:mt-14">
            <div className="relative isolate grid min-h-88 place-items-center overflow-hidden rounded-2xl bg-navy p-4 lg:min-h-96">
              <Image
                src={`/marketing/practice-areas/${sky}.webp`}
                alt=""
                fill
                unoptimized
                className="-z-10 object-cover"
              />
              <div className="w-full max-w-58 rounded-xl border border-white/80 bg-white/90 p-3.5 text-navy shadow-lg shadow-black/15 backdrop-blur-md">
                <div className="mb-3 flex items-center gap-2 border-b border-navy/15 pb-2.5">
                  <span className="grid size-7 place-items-center rounded-md bg-navy text-white">
                    <Icon className="size-4" aria-hidden="true" />
                  </span>
                  <span className="text-xs font-semibold">Matter pipeline</span>
                </div>
                <ol role="list" aria-label={`${name} stages`} className="flex flex-wrap items-center gap-y-1.5 text-xs">
                  {stages.map((stage, index) => (
                    <li key={stage} className="flex max-w-full items-center">
                      <span className="rounded-full bg-navy/8 px-2 py-1 leading-tight font-medium">{stage}</span>
                      {index < stages.length - 1 && <ChevronRight className="mx-0.5 size-3 shrink-0" aria-hidden="true" />}
                    </li>
                  ))}
                </ol>
              </div>
            </div>
            <h3 className="mt-5 font-serif text-[1.75rem] leading-tight font-medium tracking-tight">{name}</h3>
            <p className="mt-2 text-sm leading-relaxed text-muted-foreground">{body}</p>
          </li>
        ))}
      </ul>
    </Section>
  );
}
