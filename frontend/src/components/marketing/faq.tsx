import { MessageCircleQuestion } from "lucide-react";
import { Accordion, AccordionContent, AccordionItem, AccordionTrigger } from "@/components/ui/accordion";
import { CtaLink, Section, SectionHeading } from "./section";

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

/** The shadcn Accordion (Base UI underneath) in a two-column FAQ block, via shoogle.dev. */
export function Faq() {
  return (
    <Section id="faq" tone="paper">
      <div className="grid gap-12 lg:grid-cols-[1fr_1.5fr] lg:gap-20">
        <div className="lg:sticky lg:top-28 lg:self-start">
          <SectionHeading
            align="left"
            eyebrow="FAQ"
            title={
              <>
                Questions lawyers <em>ask us.</em>
              </>
            }
          />
          <div className="reveal mt-10 rounded-2xl border border-navy/10 bg-white p-6">
            <MessageCircleQuestion className="size-6 text-brass-ink" aria-hidden />
            <p className="mt-4 font-medium">Something else on your mind?</p>
            <p className="mt-1 text-sm text-muted-foreground">Ask during the pilot; we read every message.</p>
            <div className="mt-5">
              <CtaLink href="/register" variant="secondary">
                Join the pilot
              </CtaLink>
            </div>
          </div>
        </div>

        <Accordion className="reveal rounded-3xl border border-navy/10 bg-white px-6 sm:px-8">
          {questions.map(({ q, a }) => (
            <AccordionItem key={q} value={q} className="border-navy/10">
              <AccordionTrigger className="py-6 text-base hover:no-underline focus-visible:ring-brass/50 [&_[data-slot=accordion-trigger-icon]]:mt-1">
                {q}
              </AccordionTrigger>
              <AccordionContent className="pr-8 pb-6 text-base text-muted-foreground">{a}</AccordionContent>
            </AccordionItem>
          ))}
        </Accordion>
      </div>
    </Section>
  );
}
