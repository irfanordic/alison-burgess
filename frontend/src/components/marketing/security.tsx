import { Building2, Download, Fingerprint, History, Lock } from "lucide-react";
import { Section, SectionHeading } from "./section";
import "./security.css";

/**
 * Lawyers have a duty to protect client confidences, so they read this section
 * closely. Every claim must be true in production before launch
 * (docs/PRD.md §10, Non-Functional Requirements).
 */
const promises = [
  { icon: Fingerprint, title: "Two-factor sign-in", body: "Protect every account with an authenticator app, and require it for your whole firm." },
  { icon: Building2, title: "Your firm, walled off", body: "Every record belongs to your firm. Another firm asking for it gets “not found”, and automated tests check that." },
  { icon: History, title: "An audit log nobody can edit", body: "Who did what to which record, when, with the before and after. Not even the owner can change it." },
  {
    icon: Lock,
    title: "Client data protection",
    body: "Client data is encrypted in transit and at rest. Documents open only through short-lived links. Data is hosted in the US, with no third-party analytics on pages that show client information.",
  },
  { icon: Download, title: "Never locked in", body: "Export everything, every record as CSV plus all your files, whenever you like." },
];

export function Security() {
  return (
    <Section id="security">
      <SectionHeading
        title="Keep client information confidential."
        intro="Your clients trust you with the hardest moments of their lives. The software holding their files should earn that trust too."
      />
      <ul role="list" className="mt-12 grid gap-x-6 gap-y-10 text-center sm:grid-cols-4 sm:gap-y-12 lg:mt-16 lg:grid-cols-6">
        {promises.map(({ icon: Icon, title, body }) => (
          <li key={title} className="mx-auto w-full max-w-80 sm:col-span-2 sm:last:col-start-2 lg:nth-4:col-start-2 lg:last:col-start-4">
            <span className="security-icon">
              <Icon className="size-5" aria-hidden="true" />
            </span>
            <h3 className="mt-5 font-serif text-2xl leading-tight font-medium tracking-tight text-balance">{title}</h3>
            <p className="mt-2 text-sm leading-relaxed text-pretty text-muted-foreground">{body}</p>
          </li>
        ))}
      </ul>
    </Section>
  );
}
