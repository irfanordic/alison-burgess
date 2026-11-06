import { ArrowRight, Check, Clock } from "lucide-react";
import { ShineBorder } from "@/components/magicui/shine-border";
import { CtaLink, Section, SectionHeading } from "./section";

/*
 * PLACEHOLDER. Pricing is deferred until after the pilot (docs/PRD.md, Open
 * Question 8). Replace these plans with real numbers before a public launch.
 */
const pilotFeatures = [
  "Every feature on this page",
  "Unlimited matters, contacts and documents",
  "Owner, lawyer and paralegal roles",
  "Help moving your folders in",
  "A direct line to the people building it",
];

const laterFeatures = ["Everything in Pilot", "More seats and roles", "Firm-wide reporting"];

/** Pricing cards; the open plan wears Magic UI's Shine Border (via shoogle.dev). */
export function Pricing() {
  return (
    <Section id="pricing">
      <SectionHeading
        eyebrow="Pricing"
        title={
          <>
            Free while we <em>build it together.</em>
          </>
        }
        intro="Join the pilot at no cost. You'll hear about pricing well before the pilot ends, and you can export everything at any time."
      />

      <div className="mx-auto mt-16 grid max-w-5xl items-stretch gap-6 lg:grid-cols-[1.35fr_1fr]">
        <div className="reveal relative flex flex-col overflow-hidden rounded-3xl bg-white p-8 shadow-[0_32px_64px_-32px_rgb(15_30_54/0.35)] ring-1 ring-navy/10 sm:p-10">
          <ShineBorder shineColor={["#b8925a", "#22406e", "#e2c48f"]} borderWidth={1.5} duration={10} />
          <div aria-hidden className="absolute -top-24 -right-24 size-64 rounded-full bg-brass/10 blur-3xl" />

          <div className="relative flex items-center justify-between gap-4">
            <h3 className="font-serif text-2xl font-medium tracking-[-0.01em]">Pilot</h3>
            <span className="flex items-center gap-1.5 rounded-full bg-navy px-3 py-1 text-xs font-medium text-white">
              <span className="size-1.5 rounded-full bg-brass-soft" aria-hidden />
              Open now
            </span>
          </div>
          <p className="relative mt-6 flex items-baseline gap-2">
            <span className="font-serif text-6xl font-medium tracking-[-0.03em]">$0</span>
            <span className="text-muted-foreground">during the pilot</span>
          </p>
          <p className="relative mt-3 text-muted-foreground">For Massachusetts solo practices who want to shape the product.</p>

          <ul className="relative mt-8 grid flex-1 gap-3 sm:grid-cols-2">
            {pilotFeatures.map((feature) => (
              <li key={feature} className="flex gap-2.5 text-sm">
                <span className="mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-full bg-brass/15">
                  <Check className="size-3 text-brass-ink" aria-hidden />
                </span>
                {feature}
              </li>
            ))}
          </ul>
          <div className="relative mt-10 grid sm:flex sm:items-center sm:gap-5">
            <CtaLink href="/register">
              Create your firm account
              <ArrowRight className="size-4" aria-hidden />
            </CtaLink>
            <p className="mt-3 text-center text-xs text-muted-foreground sm:mt-0 sm:text-left">No card needed. Export anytime.</p>
          </div>
        </div>

        <div className="reveal flex flex-col rounded-3xl border border-dashed border-navy/20 bg-paper/60 p-8 sm:p-10">
          <div className="flex items-center justify-between gap-4">
            <h3 className="font-serif text-2xl font-medium tracking-[-0.01em]">Small firm</h3>
            <span className="flex items-center gap-1.5 rounded-full border border-navy/15 px-3 py-1 text-xs font-medium text-muted-foreground">
              <Clock className="size-3" aria-hidden />
              Later
            </span>
          </div>
          <p className="mt-6 text-muted-foreground">2–10 lawyers</p>
          <p className="mt-3 text-muted-foreground">The same practice areas, more people. The data model is ready for it already.</p>
          <ul className="mt-8 flex-1 space-y-3">
            {laterFeatures.map((feature) => (
              <li key={feature} className="flex gap-2.5 text-sm">
                <Check className="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden />
                {feature}
              </li>
            ))}
          </ul>
          <div className="mt-10 grid">
            <CtaLink href="/register" variant="secondary">
              Start as a solo practice
            </CtaLink>
          </div>
        </div>
      </div>
    </Section>
  );
}
