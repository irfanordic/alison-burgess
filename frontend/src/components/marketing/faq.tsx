import { RevealOnScroll } from "./reveal-on-scroll";
import { Section, SectionHeading } from "./section";
import "./faq.css";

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
      <SectionHeading
        title="Frequently asked questions"
        intro="Something else on your mind? Ask during the pilot; we read every message."
      />
      <RevealOnScroll className="mx-auto mt-10 max-w-[53rem] sm:mt-12" selector=".faq-card" enterClass="faq-card-enter">
        <ol role="list" className="grid gap-4 md:grid-cols-2">
          {questions.map(({ q, a }, index) => (
            <li key={q} className="faq-card min-w-0 rounded-lg border bg-card p-5 sm:p-6">
              <div className="flex items-start gap-3">
                <span aria-hidden="true" className="grid size-8 shrink-0 place-items-center rounded-md bg-navy/10 text-sm font-semibold text-navy">
                  {index + 1}
                </span>
                <h3 className="pt-0.5 font-serif text-2xl leading-tight font-medium tracking-tight text-pretty">{q}</h3>
              </div>
              <p className="mt-3 text-sm leading-relaxed text-pretty text-muted-foreground">{a}</p>
            </li>
          ))}
        </ol>
      </RevealOnScroll>
    </Section>
  );
}
