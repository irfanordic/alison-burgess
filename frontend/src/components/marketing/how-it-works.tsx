import { Section, SectionHeading } from "./section";

const steps = [
  {
    title: "Check for conflicts, open the matter",
    body: "Add the client, run the conflict check, record your decision and open the matter with its people and roles. Aim: under three minutes.",
  },
  {
    title: "Let the rules count the days",
    id: "deadline-workflow",
    body: "Enter the trigger date, such as the petition filing. Deadlines appear with their source, and you confirm each one. Reminders take it from there.",
  },
  {
    title: "Track time, then get paid",
    id: "billing-workflow",
    body: "Run the timer as you work. Turn unbilled time, costs or a flat fee into an invoice PDF, record payments and see who still owes what.",
  },
];

export function HowItWorks() {
  return (
    <Section id="how-it-works" tone="plain">
      <SectionHeading align="left" title="From first call to final invoice." />
      <ol className="mt-10 grid list-decimal gap-6 pl-7 marker:font-semibold marker:text-navy md:grid-cols-3 md:gap-10">
        {steps.map((step) => (
          <li key={step.title} id={step.id} className="scroll-mt-16 border-t pt-4">
            <h3 className="font-serif text-2xl font-medium">{step.title}</h3>
            <p className="mt-2 text-sm text-muted-foreground">{step.body}</p>
          </li>
        ))}
      </ol>
    </Section>
  );
}
