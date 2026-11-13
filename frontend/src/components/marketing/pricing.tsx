import { Check } from "lucide-react";
import { Card } from "@/components/ui/card";
import { cn } from "@/lib/utils";
import { CtaLink, Section, SectionHeading } from "./section";

/*
 * PLACEHOLDER. Pricing is deferred until after the pilot (docs/PRD.md, Open
 * Question 8). Replace these plans with real numbers before a public launch.
 */
const plans = [
  {
    name: "Pilot",
    price: "$0",
    period: "during the pilot",
    blurb: "For Massachusetts solo practices who want to shape the product.",
    features: [
      "Every feature on this page",
      "Unlimited matters, contacts and documents",
      "Owner, lawyer and paralegal roles",
      "Help moving your folders in",
      "A direct line to the people building it",
    ],
    cta: { href: "/register", label: "Create your firm account" },
    featured: true,
  },
  {
    name: "Small firm",
    price: "Later",
    period: "2–10 lawyers",
    blurb: "The same practice areas, more people. The data model is ready for it already.",
    features: ["Everything in Pilot", "More seats and roles", "Firm-wide reporting"],
    cta: { href: "/register", label: "Start as a solo practice" },
    featured: false,
  },
];

export function Pricing() {
  return (
    <Section id="pricing" tone="muted">
      <SectionHeading
        title="Free during the pilot."
        intro="Join the pilot at no cost. You'll hear about pricing well before the pilot ends, and you can export everything at any time."
      />
      <ul className="mx-auto mt-14 grid max-w-4xl gap-6 md:grid-cols-2">
        {plans.map((plan) => (
          <li key={plan.name} className="min-w-0">
            <Card className={cn(
              "h-full gap-0 rounded-2xl border bg-background p-6 ring-0 sm:p-8",
              plan.featured && "border-navy bg-[#f5f7fb] ring-1 ring-navy",
            )}>
              <div className="flex items-center justify-between">
                <h3 className="font-serif text-xl font-semibold tracking-[-0.01em]">{plan.name}</h3>
                {plan.featured && (
                  <span className="rounded-full bg-navy px-2.5 py-0.5 text-xs font-medium text-white">Open now</span>
                )}
              </div>
              <p className="mt-5 flex items-baseline gap-2">
                <span className="font-serif text-4xl font-semibold">{plan.price}</span>
                <span className="text-sm text-muted-foreground">{plan.period}</span>
              </p>
              <p className="mt-3 text-sm text-muted-foreground">{plan.blurb}</p>
              <ul className="mt-6 flex-1 space-y-2.5">
                {plan.features.map((feature) => (
                  <li key={feature} className="flex gap-2.5 text-sm">
                    <Check className="mt-0.5 size-4 shrink-0 text-emerald-600" aria-hidden />
                    {feature}
                  </li>
                ))}
              </ul>
              <div className="mt-8 grid">
                <CtaLink href={plan.cta.href} variant={plan.featured ? "primary" : "secondary"}>
                  {plan.cta.label}
                </CtaLink>
              </div>
            </Card>
          </li>
        ))}
      </ul>
    </Section>
  );
}
