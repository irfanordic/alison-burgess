import { ArrowRight } from "lucide-react";
import { Container, CtaLink } from "./section";
import { DashboardMock } from "./mocks";

export function Hero() {
  return (
    <section className="overflow-hidden border-b bg-[#ebeef2]" aria-labelledby="marketing-title">
      <Container className="grid items-center gap-12 py-16 sm:py-20 lg:grid-cols-[1fr_1fr] lg:gap-16 lg:py-28">
        <div className="min-w-0">
          <h1 id="marketing-title" className="max-w-xl font-serif text-[clamp(3.25rem,6vw,6.25rem)] leading-[0.92] font-medium tracking-[-0.055em] text-balance">
            A clearer way to run your law practice.
          </h1>
          <p className="mt-6 max-w-md text-lg leading-relaxed text-muted-foreground">
            Manage matters, court deadlines and billing in one workspace built for Massachusetts solo lawyers.
          </p>
          <div className="mt-8 flex flex-wrap items-center gap-3">
            <CtaLink href="/register">
              Create your firm account <ArrowRight className="size-4" aria-hidden />
            </CtaLink>
            <CtaLink href="#how-it-works" variant="secondary">See how it works</CtaLink>
          </div>
          <p className="mt-4 text-sm text-muted-foreground">Free during the pilot. Export your data at any time.</p>
        </div>

        <div className="min-w-0 rounded-2xl bg-navy-strong px-3 pt-5 pb-3 sm:px-7 sm:pt-8 sm:pb-4">
          <DashboardMock />
          <p className="mt-4 text-right text-xs text-navy-soft">Workspace preview with sample data</p>
        </div>
      </Container>
    </section>
  );
}
