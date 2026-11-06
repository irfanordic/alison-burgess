import { ArrowRight } from "lucide-react";
import Image from "next/image";
import { AnimatedGridPattern } from "@/components/magicui/animated-grid-pattern";
import { Container, CtaLink } from "./section";

/** Closing call to action on deep navy, with Magic UI's Animated Grid Pattern (via shoogle.dev). */
export function FinalCta() {
  return (
    <section className="bg-paper pb-24 md:pb-32">
      <Container>
        <div className="reveal relative isolate overflow-hidden rounded-[2rem] bg-navy-deep px-6 py-20 text-center text-white md:px-12 md:py-28">
          <AnimatedGridPattern
            numSquares={20}
            maxOpacity={0.12}
            duration={3}
            width={48}
            height={48}
            className="-z-10 stroke-white/[0.06] text-brass mask-[radial-gradient(ellipse_at_center,black,transparent_70%)]"
          />
          <div aria-hidden className="absolute -bottom-40 left-1/2 -z-10 h-80 w-[40rem] -translate-x-1/2 rounded-full bg-brass/20 blur-3xl" />

          {/* The default mark draws its own white face on dark backgrounds (docs/brand.md). */}
          <Image src="/brand/alison-burgess-mark.svg" alt="" width={56} height={56} className="mx-auto" />
          <h2 className="mx-auto mt-8 max-w-3xl font-serif text-4xl leading-[1.05] font-medium tracking-[-0.025em] text-balance md:text-6xl">
            Close the folders. <em className="font-normal text-brass-soft italic">Open your practice.</em>
          </h2>
          <p className="mx-auto mt-6 max-w-xl text-lg text-white/70">Set up your firm in a few minutes, free during the pilot.</p>
          <div className="mt-10 flex flex-col justify-center gap-3 sm:flex-row">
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
