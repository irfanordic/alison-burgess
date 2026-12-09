import { ArrowRight } from "lucide-react";
import { CtaWorkflowArt } from "./cta-workflow-art";
import { Container, CtaLink } from "./section";

export function FinalCta() {
  return (
    <section aria-labelledby="final-cta-title" className="py-12 sm:py-16 lg:py-20">
      <Container>
        <div className="rounded-lg bg-muted/70 px-4 pt-12 pb-3 sm:px-8 sm:pt-16 lg:pt-20">
          <div className="mx-auto max-w-3xl text-center">
            <p className="text-sm font-medium text-navy">Free during the pilot</p>
            <h2 id="final-cta-title" className="mt-4 font-serif text-4xl leading-[1.03] font-medium tracking-[-0.04em] text-balance sm:text-5xl lg:text-6xl">
              Open your first matter.
            </h2>
            <p className="mt-4 text-lg text-muted-foreground">Set up your firm in a few minutes.</p>
            <div className="mt-7 flex flex-wrap justify-center gap-3 sm:mt-8">
              <CtaLink href="/register">
                Create your firm account
                <ArrowRight className="size-4" aria-hidden="true" />
              </CtaLink>
              <CtaLink href="/login" variant="secondary">
                Log in
              </CtaLink>
            </div>
          </div>
          <CtaWorkflowArt />
        </div>
      </Container>
    </section>
  );
}
