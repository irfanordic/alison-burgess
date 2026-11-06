import { Section, SectionHeading } from "./section";

const steps = [
  {
    title: "Check for conflicts, open the matter",
    body: "Add the client, run the conflict check, record your decision and open the matter with its people and roles. Aim: under three minutes.",
  },
  {
    title: "Let the rules count the days",
    body: "Enter the trigger date, such as the petition filing. Deadlines appear with their source, and you confirm each one. Reminders take it from there.",
  },
  {
    title: "Track time, then get paid",
    body: "Run the timer as you work. Turn unbilled time, costs or a flat fee into an invoice PDF, record payments and see who still owes what.",
  },
];

export function HowItWorks() {
  return (
    <Section id="how-it-works" tone="muted">
      <SectionHeading eyebrow="How it works" title="From first call to final invoice." />
      <ol className="mt-14 grid gap-6 md:grid-cols-3">
        {steps.map((step, i) => (
          <li key={step.title} className="relative rounded-xl border bg-background p-7">
            <span className="font-serif text-5xl leading-none font-semibold text-navy/20" aria-hidden>
              {String(i + 1).padStart(2, "0")}
            </span>
            <h3 className="mt-4 text-lg font-medium">{step.title}</h3>
            <p className="mt-2 text-sm text-muted-foreground">{step.body}</p>
          </li>
        ))}
      </ol>
    </Section>
  );
}
