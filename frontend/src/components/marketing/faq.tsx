import { Accordion, AccordionContent, AccordionItem, AccordionTrigger } from "@/components/ui/accordion";
import { Section, SectionHeading } from "./section";

const questions = [
  {
    q: "Is it only for Massachusetts?",
    a: "For now, yes. Deadline rules and court holidays are stored as data rather than written into the code, so other states can be added later without a rebuild.",
  },
  {
    q: "Can I trust the computed deadlines?",
    a: "Every deadline shows the rule it came from, the statute or court rule behind it, and the dates it used. Each one stays marked “Unconfirmed” until you check and confirm it. The software does the counting; you keep the judgment.",
  },
  {
    q: "Can a paralegal use it without seeing my finances?",
    a: "Yes. Paralegals can create contacts, matters, tasks and documents, but can't see billing or firm financials unless you allow it. They can prepare conflict decisions and deadlines for you to confirm.",
  },
  {
    q: "Does it handle court-appointed (CPCS) and pro bono work?",
    a: "Yes. Each matter has a payer type: flat fee, hourly, flat fee plus hourly, court-appointed or pro bono. Court-appointed matters are kept off client invoices, and pro bono time is tracked but can never be billed.",
  },
  {
    q: "Does it hold client money or manage my IOLTA account?",
    a: "No. You can record payments against invoices, but trust accounting needs expert review before we build it. Your trust account stays where it is.",
  },
  {
    q: "Does it use AI?",
    a: "Not today. We're focused on getting the essentials right first. If AI features ever arrive, they'll be optional and follow ABA Formal Opinion 512.",
  },
  {
    q: "How do I move my existing folders in?",
    a: "During the pilot we'll help you bring your active matters across. The goal is to have everything moved within two weeks.",
  },
  {
    q: "What if I want to leave?",
    a: "Export everything whenever you like: every record as CSV and all your documents in a ZIP file. Your data is yours.",
  },
];

export function Faq() {
  return (
    <Section id="faq">
      <div className="grid gap-12 lg:grid-cols-[1fr_1.6fr] lg:gap-20">
        <SectionHeading
          align="left"
          title="Frequently asked questions"
          intro="Something else on your mind? Ask during the pilot; we read every message."
        />
        <Accordion className="rounded-2xl border bg-card px-4 sm:px-6">
          {questions.map(({ q, a }) => (
            <AccordionItem key={q} value={q}>
              <AccordionTrigger className="gap-4 py-5 text-base hover:no-underline">
                {q}
              </AccordionTrigger>
              <AccordionContent className="pr-8 pb-5 text-base text-muted-foreground">
                {a}
              </AccordionContent>
            </AccordionItem>
          ))}
        </Accordion>
      </div>
    </Section>
  );
}
