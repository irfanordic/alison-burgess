import { Clock, UserRound } from "lucide-react";
import "./how-it-works.css";

const steps = [
  {
    title: "Check for conflicts",
    body: "Search existing contacts and matters for possible matches. Review who was involved and record your decision before taking the case.",
    when: "At intake",
  },
  {
    title: "Open the matter",
    body: "Choose the practice area, add the client, and link the other participants. Record each person’s role so you can see who’s involved as the matter moves forward.",
    when: "When the case opens",
  },
  {
    id: "deadline-workflow",
    title: "Confirm court deadlines",
    body: "Enter the filing or hearing date. Review each calculated deadline and its source, then confirm the date so reminders can help you stay on track.",
    when: "When a date is entered",
  },
  {
    id: "billing-workflow",
    title: "Track time as you work",
    body: "Start the timer on the matter or enter time by hand. When you’re ready to bill, review the time you’ve recorded for that case.",
    when: "During the matter",
  },
  {
    title: "Invoice and record payment",
    body: "Turn unbilled time, costs, or a flat fee into an invoice PDF. As payments come in, record them against the invoice and see the remaining balance.",
    when: "At billing time",
  },
];

export function HowItWorks() {
  return (
    <section
      id="how-it-works"
      aria-labelledby="workflow-heading"
      className="scroll-mt-16 bg-white font-sans text-[#202020]"
    >
      <div className="mx-auto max-w-7xl px-4 py-16 md:px-6 md:py-24">
        <header className="flex items-center gap-5 border-b border-[#dedede] pb-6">
          <h2
            id="workflow-heading"
            className="workflow-heading min-w-0 text-3xl font-bold tracking-tight md:text-5xl md:leading-none"
          >
            From first call to final invoice.
          </h2>
          <span aria-hidden="true" className="h-9 w-px shrink-0 bg-[#dedede]" />
          <div className="flex items-center gap-2.5">
            <span aria-hidden="true" className="size-2.5 shrink-0 bg-[#333]" />
            <span className="text-base font-bold tracking-widest text-[#707070] uppercase">Practice workflow</span>
          </div>
        </header>

        <ol
          role="list"
          className="relative mx-auto mt-12 max-w-3xl before:absolute before:inset-y-0 before:left-5 before:w-px before:bg-[#dedede] md:mt-16"
        >
          {steps.map((step, index) => (
            <li
              key={step.title}
              id={step.id}
              tabIndex={step.id ? -1 : undefined}
              className="group relative scroll-mt-16 pb-12 pl-16 last:pb-0 focus-visible:outline-2 focus-visible:outline-offset-4"
            >
              <span
                aria-hidden="true"
                className="absolute top-0 left-0 grid size-10 place-items-center rounded-[6px] border-2 border-[#333] bg-white text-lg font-bold text-[#333] group-hover:bg-[#333] group-hover:text-white motion-safe:transition-colors motion-safe:duration-150"
              >
                {index + 1}
              </span>
              <h3 className="text-2xl leading-8 font-bold tracking-tight">{step.title}</h3>
              <p className="mt-3 text-lg leading-relaxed text-[#707070]">{step.body}</p>
              <div className="mt-5 flex flex-wrap items-center gap-x-6 gap-y-2 text-base text-[#707070]">
                <span className="inline-flex items-center gap-2">
                  <Clock aria-hidden="true" className="size-4 shrink-0 text-[#333]" />
                  {step.when}
                </span>
                <span className="inline-flex items-center gap-2">
                  <UserRound aria-hidden="true" className="size-4 shrink-0 text-[#333]" />
                  Lead: You
                </span>
              </div>
            </li>
          ))}
        </ol>
      </div>
    </section>
  );
}
