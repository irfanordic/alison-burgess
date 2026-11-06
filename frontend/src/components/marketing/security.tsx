import { Building2, Download, EyeOff, Fingerprint, History, Lock } from "lucide-react";
import { ShineBorder } from "@/components/magicui/shine-border";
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

// Fictional entries, styled like the real audit log page.
const auditRows = [
  { who: "Dana H.", what: "viewed", target: "Matter of J. Whitcombe", when: "9:14 am" },
  { who: "Sam P. (paralegal)", what: "proposed deadline", target: "Hearing, Nov 17", when: "9:20 am" },
  { who: "Dana H.", what: "confirmed deadline", target: "Hearing, Nov 17", when: "9:22 am" },
  { who: "Dana H.", what: "downloaded export", target: "All records (CSV)", when: "10:02 am" },
];

/** Dark band with Magic UI's Shine Border (via shoogle.dev) around the audit log card. */
export function Security() {
  return (
    <Section id="security" tone="deep" className="overflow-hidden">
      {/* Dotted paper texture and a brass glow, both purely decorative. */}
      <div
        aria-hidden
        className="absolute inset-0 bg-[radial-gradient(rgb(255_255_255/0.07)_1px,transparent_1px)] bg-size-[22px_22px] mask-[radial-gradient(ellipse_at_center,black,transparent_75%)]"
      />
      <div aria-hidden className="absolute -top-48 left-1/2 h-96 w-[48rem] -translate-x-1/2 rounded-full bg-brass/15 blur-3xl" />

      <div className="relative grid gap-16 lg:grid-cols-[1fr_1.25fr] lg:gap-20">
        <div>
          <SectionHeading
            onDark
            align="left"
            eyebrow="Security & confidentiality"
            title={
              <>
                Built for the duty of <em>confidentiality.</em>
              </>
            }
            intro="Your clients trust you with the hardest moments of their lives. The software holding their files should earn that trust too."
          />

          <figure
            role="img"
            aria-label="An audit log listing who viewed, proposed, confirmed and exported records, with times."
            className="reveal relative mt-12 rounded-2xl bg-white/[0.04] p-5 backdrop-blur"
          >
            <ShineBorder shineColor={["#b8925a", "#e2c48f", "#b9cbe8"]} borderWidth={1} duration={12} />
            <div className="flex items-center justify-between border-b border-white/10 pb-3">
              <p className="flex items-center gap-2 text-sm font-medium">
                <History className="size-4 text-brass-soft" aria-hidden />
                Audit log
              </p>
              <span className="flex items-center gap-1.5 rounded-full bg-white/10 px-2 py-0.5 text-[11px] text-white/80">
                <Lock className="size-3" aria-hidden />
                Read-only
              </span>
            </div>
            <ul className="mt-2 divide-y divide-white/5 text-sm">
              {auditRows.map((row) => (
                <li key={row.what + row.when} className="flex items-baseline justify-between gap-4 py-2.5">
                  <span className="min-w-0 truncate text-white/70">
                    <span className="font-medium text-white">{row.who}</span> {row.what} · {row.target}
                  </span>
                  <span className="shrink-0 font-mono text-xs text-white/70 tabular-nums">{row.when}</span>
                </li>
              ))}
            </ul>
          </figure>
        </div>

        <ul className="grid content-start gap-px overflow-hidden rounded-2xl bg-white/10 sm:grid-cols-2">
          {promises.map(({ icon: Icon, title, body }) => (
            <li key={title} className="reveal bg-navy-deep p-7 transition-colors hover:bg-[#13264a]">
              <span className="flex size-10 items-center justify-center rounded-xl bg-brass/15 ring-1 ring-brass/30">
                <Icon className="size-5 text-brass-soft" aria-hidden />
              </span>
              <h3 className="mt-5 font-medium">{title}</h3>
              <p className="mt-2 text-sm text-white/70">{body}</p>
            </li>
          ))}
        </ul>
      </div>
    </Section>
  );
}
