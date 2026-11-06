import Image from "next/image";
import Link from "next/link";
import type { ReactNode } from "react";
import { cn } from "@/lib/utils";

/**
 * Building blocks shared by every marketing section, so spacing, widths and
 * headings stay consistent. Change them here and every section follows.
 */

export function Container({ className, children }: { className?: string; children: ReactNode }) {
  return <div className={cn("mx-auto w-full max-w-6xl px-4 md:px-6", className)}>{children}</div>;
}

const tones = {
  plain: "bg-background",
  paper: "bg-paper",
  /** Deep navy band. Pair with `onDark` on SectionHeading. */
  deep: "bg-navy-deep text-white",
};

/** A full-width band of the page. `id` is what the header's #anchor links jump to. */
export function Section({
  id,
  tone = "plain",
  className,
  children,
}: {
  id?: string;
  tone?: keyof typeof tones;
  className?: string;
  children: ReactNode;
}) {
  return (
    // scroll-mt keeps the floating header from covering the heading after an #anchor jump.
    <section id={id} className={cn("relative scroll-mt-24 py-24 md:py-32", tones[tone], className)}>
      <Container className="relative">{children}</Container>
    </section>
  );
}

/**
 * Eyebrow, title and intro. Wrap a word of the title in <em> to set it in
 * brass italic, the page's one typographic flourish.
 */
export function SectionHeading({
  eyebrow,
  title,
  intro,
  align = "center",
  onDark = false,
}: {
  eyebrow: string;
  title: ReactNode;
  intro?: ReactNode;
  align?: "center" | "left";
  onDark?: boolean;
}) {
  return (
    <div className={cn("reveal max-w-2xl space-y-5", align === "center" && "mx-auto text-center")}>
      <p
        className={cn(
          "inline-flex items-center gap-3 text-xs font-semibold tracking-[0.18em] uppercase",
          onDark ? "text-brass-soft" : "text-brass-ink",
        )}
      >
        <span aria-hidden className="h-px w-8 bg-current opacity-60" />
        {eyebrow}
        {align === "center" && <span aria-hidden className="h-px w-8 bg-current opacity-60" />}
      </p>
      <h2
        className={cn(
          "font-serif text-4xl leading-[1.08] font-medium tracking-[-0.02em] text-balance md:text-5xl",
          "[&_em]:font-normal [&_em]:italic",
          onDark ? "[&_em]:text-brass-soft" : "[&_em]:text-brass-ink",
        )}
      >
        {title}
      </h2>
      {intro && (
        <p className={cn("text-lg text-pretty", onDark ? "text-white/70" : "text-muted-foreground")}>{intro}</p>
      )}
    </div>
  );
}

/** The panda mark with the "Alison Burgess" wordmark in Newsreader (see docs/brand.md). */
export function Logo({ className }: { className?: string }) {
  return (
    <span className={cn("flex items-center gap-2.5", className)}>
      <Image src="/brand/alison-burgess-mark.svg" alt="" width={28} height={28} />
      <span className="font-serif text-lg font-semibold tracking-[-0.01em] whitespace-nowrap">Alison Burgess</span>
    </span>
  );
}

const ctaBase =
  "inline-flex h-11 items-center justify-center gap-2 rounded-full px-6 text-sm font-medium whitespace-nowrap transition-all outline-none focus-visible:ring-3 focus-visible:ring-brass/60 [&_svg]:transition-transform hover:[&_svg]:translate-x-0.5";

export const ctaStyles = {
  // The inset highlight gives the button a slight pressed-paper edge instead of a flat fill.
  primary: `${ctaBase} bg-navy text-white shadow-[inset_0_1px_0_rgb(255_255_255/0.18),0_1px_2px_rgb(15_30_54/0.35),0_8px_24px_-8px_rgb(34_64_110/0.6)] hover:bg-navy-strong`,
  secondary: `${ctaBase} border border-navy/15 bg-white/70 text-foreground backdrop-blur hover:border-navy/30 hover:bg-white`,
  /** For use on the deep navy sections. */
  light: `${ctaBase} bg-white text-navy-deep shadow-[0_8px_24px_-8px_rgb(0_0_0/0.5)] hover:bg-paper`,
  ghostLight: `${ctaBase} border border-white/25 text-white hover:border-white/50 hover:bg-white/5`,
};

export function CtaLink({
  href,
  variant = "primary",
  children,
}: {
  href: string;
  variant?: keyof typeof ctaStyles;
  children: ReactNode;
}) {
  return (
    <Link href={href} className={ctaStyles[variant]}>
      {children}
    </Link>
  );
}
