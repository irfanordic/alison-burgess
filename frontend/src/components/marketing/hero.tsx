import { ArrowRight, CalendarClock, Check } from "lucide-react";
import { AnimatedGridPattern } from "@/components/magicui/animated-grid-pattern";
import { AnimatedShinyText } from "@/components/magicui/animated-shiny-text";
import { BlurFade } from "@/components/magicui/blur-fade";
import { BorderBeam } from "@/components/magicui/border-beam";
import type { ReactNode } from "react";
import { AppMock } from "./mocks";
import { Container, CtaLink } from "./section";

const reassurances = ["Massachusetts deadline rules built in", "Export all your data, anytime", "Free during the pilot"];

/**
 * Hero. Blocks from Magic UI via shoogle.dev: Animated Grid Pattern (background),
 * Animated Shiny Text (the pill), Blur Fade (entrance) and Border Beam (the window).
 */
export function Hero() {
  return (
    <section className="relative isolate overflow-hidden bg-linear-to-b from-paper via-paper to-background">
      <AnimatedGridPattern
        numSquares={24}
        maxOpacity={0.06}
        duration={3}
        width={56}
        height={56}
        className="-z-10 stroke-navy/[0.07] text-navy mask-[radial-gradient(ellipse_70%_60%_at_50%_0%,black,transparent)]"
      />
      {/* A low brass glow behind the headline, so the top of the page feels lit, not flat. */}
      <div
        aria-hidden
        className="absolute inset-x-0 -top-40 -z-10 mx-auto h-[36rem] max-w-4xl rounded-full bg-[radial-gradient(closest-side,rgb(184_146_90/0.22),transparent)] blur-2xl"
      />

      <Container className="pt-32 text-center md:pt-44">
        <BlurFade>
          <a
            href="#how-it-works"
            className="group inline-flex items-center gap-2 rounded-full border border-navy/10 bg-white/80 py-1 pr-3 pl-1 text-sm shadow-xs backdrop-blur transition-colors hover:border-navy/25"
          >
            <span className="rounded-full bg-navy px-2.5 py-0.5 text-xs font-medium text-white">Pilot</span>
            <AnimatedShinyText className="text-foreground/80">Built with a Massachusetts solo practice</AnimatedShinyText>
            <ArrowRight className="size-3.5 text-muted-foreground transition-transform group-hover:translate-x-0.5" aria-hidden />
          </a>
        </BlurFade>

        <BlurFade delay={0.08}>
          <h1 className="mx-auto mt-8 max-w-4xl font-serif text-[2.75rem] leading-[1.02] font-medium tracking-[-0.03em] text-balance sm:text-6xl lg:text-7xl">
            Your practice, out of the folders and into{" "}
            <em className="font-normal text-brass-ink italic">one calm place.</em>
          </h1>
        </BlurFade>

        <BlurFade delay={0.16}>
          <p className="mx-auto mt-6 max-w-2xl text-lg text-pretty text-muted-foreground md:text-xl">
            Matters, court deadlines, conflict checks, time and billing, together at last. Made for solo lawyers in
            estate planning, probate, guardianship and mental-health defense.
          </p>
        </BlurFade>

        <BlurFade delay={0.24}>
          <div className="mt-9 flex flex-col justify-center gap-3 sm:flex-row">
            <CtaLink href="/register">
              Create your firm account
              <ArrowRight className="size-4" aria-hidden />
            </CtaLink>
            <CtaLink href="#how-it-works" variant="secondary">
              See how it works
            </CtaLink>
          </div>
          <ul className="mt-8 flex flex-wrap justify-center gap-x-6 gap-y-2 text-sm text-muted-foreground">
            {reassurances.map((item) => (
              <li key={item} className="flex items-center gap-1.5">
                <Check className="size-4 text-brass-ink" aria-hidden />
                {item}
              </li>
            ))}
          </ul>
        </BlurFade>
      </Container>

      <Container className="relative mt-16 max-w-6xl md:mt-20">
        <BlurFade delay={0.35} offset={32}>
          {/* The window is cropped by a fade at the bottom, so it reads as "there's more" without a hard edge. */}
          <div className="relative mask-[linear-gradient(to_bottom,black_75%,transparent)]">
            <div className="relative rounded-2xl border border-navy/10 bg-white/50 p-2 shadow-2xl shadow-navy/10 backdrop-blur-sm">
              <AppMock />
              <BorderBeam size={220} duration={10} borderWidth={1.5} />
            </div>
          </div>

          <FloatingNote
            className="bottom-12 -left-2 lg:-left-10"
            icon={<CalendarClock className="size-4 text-navy" aria-hidden />}
            title="Veterans Day skipped"
            body="Nov 11 is a Massachusetts legal holiday, so it isn't counted."
          />
        </BlurFade>
      </Container>
    </section>
  );
}

function FloatingNote({ className, icon, title, body }: { className: string; icon: ReactNode; title: string; body: string }) {
  return (
    <div
      aria-hidden
      className={`absolute hidden w-60 rounded-xl border bg-white/90 p-3.5 text-left shadow-xl shadow-navy/10 backdrop-blur md:block ${className}`}
    >
      <p className="flex items-center gap-2 text-sm font-medium">
        {icon}
        {title}
      </p>
      <p className="mt-1 text-xs text-muted-foreground">{body}</p>
    </div>
  );
}
