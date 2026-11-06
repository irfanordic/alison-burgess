import { ArrowRight, Check } from "lucide-react";
import { Container, CtaLink } from "./section";
import { DashboardMock } from "./mocks";

const reassurances = ["Massachusetts deadline rules built in", "Export all your data, anytime", "Free during the pilot"];

export function Hero() {
  return (
    <section className="relative overflow-hidden border-b">
      {/* Faint grid behind the hero, fading out toward the bottom. */}
      <div
        aria-hidden
        className="absolute inset-0 -z-10 bg-[linear-gradient(to_right,var(--border)_1px,transparent_1px),linear-gradient(to_bottom,var(--border)_1px,transparent_1px)] mask-[linear-gradient(to_bottom,black,transparent_85%)] bg-size-[48px_48px] opacity-60"
      />
      <Container className="grid grid-cols-1 items-center gap-14 py-16 md:py-24 lg:grid-cols-[1.05fr_1fr] lg:gap-12">
        <div className="space-y-8">
          <p className="inline-flex items-center gap-2 rounded-full border bg-background px-3 py-1 text-sm text-muted-foreground">
            <span className="size-1.5 rounded-full bg-emerald-500" aria-hidden />
            Built with a Massachusetts solo practice
          </p>

          <div className="space-y-5">
            <h1 className="font-serif text-4xl leading-[1.08] font-semibold tracking-[-0.015em] text-balance sm:text-5xl lg:text-6xl">
              Your practice, out of the folders and into one calm place.
            </h1>
            <p className="max-w-xl text-lg text-pretty text-muted-foreground">
              Matters, court deadlines, conflict checks, time and billing, together at last. Made for solo lawyers in
              estate planning, probate, guardianship and mental-health defense.
            </p>
          </div>

          <div className="flex flex-col gap-3 sm:flex-row">
            <CtaLink href="/register">
              Create your firm account
              <ArrowRight className="size-4" aria-hidden />
            </CtaLink>
            <CtaLink href="#how-it-works" variant="secondary">
              See how it works
            </CtaLink>
          </div>

          <ul className="flex flex-wrap gap-x-6 gap-y-2 text-sm text-muted-foreground">
            {reassurances.map((item) => (
              <li key={item} className="flex items-center gap-1.5">
                <Check className="size-4 text-emerald-600" aria-hidden />
                {item}
              </li>
            ))}
          </ul>
        </div>

        <DashboardMock />
      </Container>
    </section>
  );
}
