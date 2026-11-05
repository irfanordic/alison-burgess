import { ArrowRight } from "lucide-react";
import { Container, CtaLink } from "./section";

export function FinalCta() {
  return (
    <section className="pb-20 md:pb-28">
      <Container>
        <div className="relative overflow-hidden rounded-3xl bg-navy px-6 py-16 text-center text-white md:px-12 md:py-20">
          {/* Soft light in one corner so the block isn't a flat rectangle. */}
          <div aria-hidden className="absolute -top-32 -right-32 size-96 rounded-full bg-white/10 blur-3xl" />
          <h2 className="relative mx-auto max-w-2xl font-serif text-3xl leading-tight font-semibold tracking-[-0.01em] text-balance md:text-5xl">
            Close the folders. Open your practice.
          </h2>
          <p className="relative mx-auto mt-5 max-w-xl text-lg text-white/75">
            Set up your firm in a few minutes, free during the pilot.
          </p>
          <div className="relative mt-9 flex flex-col justify-center gap-3 sm:flex-row">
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
