import { Building2, Download, EyeOff, Fingerprint, History, Lock } from "lucide-react";
import { Section, SectionHeading } from "./section";

/**
 * Lawyers have a duty to protect client confidences, so they read this section
 * closely. Every claim must be true in production before launch
 * (docs/PRD.md §10, Non-Functional Requirements).
 */
const promises = [
  { icon: Fingerprint, title: "Two-factor sign-in", body: "Protect every account with an authenticator app, and require it for your whole firm." },
  { icon: Building2, title: "Your firm, walled off", body: "Every record belongs to your firm. Another firm asking for it gets “not found”, and automated tests check that." },
  { icon: History, title: "An audit log nobody can edit", body: "Who did what to which record, when, with the before and after. Not even the owner can change it." },
  { icon: Lock, title: "Encrypted, everywhere", body: "Encrypted in transit and at rest. Documents open only through short-lived links." },
  { icon: EyeOff, title: "No trackers on client data", body: "Hosted in the US, with no third-party analytics on pages that show client information." },
  { icon: Download, title: "Never locked in", body: "Export everything, every record as CSV plus all your files, whenever you like." },
];

export function Security() {
  return (
    <Section id="security" tone="navy">
      <SectionHeading
        onDark
        eyebrow="Security & confidentiality"
        title="Built for the duty of confidentiality."
        intro="Your clients trust you with the hardest moments of their lives. The software holding their files should earn that trust too."
      />
      <ul className="mt-14 grid gap-px overflow-hidden rounded-xl bg-white/10 sm:grid-cols-2 lg:grid-cols-3">
        {promises.map(({ icon: Icon, title, body }) => (
          <li key={title} className="bg-navy p-7">
            <Icon className="size-6 text-navy-soft" aria-hidden />
            <h3 className="mt-4 font-medium">{title}</h3>
            <p className="mt-2 text-sm text-white/70">{body}</p>
          </li>
        ))}
      </ul>
    </Section>
  );
}
