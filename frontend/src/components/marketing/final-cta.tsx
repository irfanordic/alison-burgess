import { ArrowRight } from "lucide-react";
import { Container, CtaLink } from "./section";

export function FinalCta() {
  return (
    <section className="py-12 sm:py-16">
      <Container>
        <div className="rounded-2xl bg-navy-strong px-6 py-12 text-white sm:px-10 lg:flex lg:items-center lg:justify-between lg:gap-8">
          <div>
            <h2 className="font-serif text-4xl leading-none font-medium tracking-tight text-balance md:text-5xl">
              Open your first matter.
            </h2>
            <p className="mt-4 text-white/80">
              Set up your firm in a few minutes, free during the pilot.
            </p>
          </div>
          <div className="mt-6 flex flex-wrap gap-3 lg:mt-0">
            <CtaLink href="/register" variant="light">
              Create your firm account
              <ArrowRight className="size-4" aria-hidden />
            </CtaLink>
            <CtaLink href="/login" variant="ghostLight">
              Log in
            </CtaLink>
          </div>
        </div>
      </Container>
    </section>
  );
}
