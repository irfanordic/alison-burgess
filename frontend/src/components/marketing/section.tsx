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
  muted: "bg-muted/60",
  navy: "bg-navy text-white",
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
    // scroll-mt keeps the sticky header from covering the heading after an #anchor jump.
    <section id={id} className={cn("scroll-mt-16 py-20 md:py-28", tones[tone], className)}>
      <Container>{children}</Container>
    </section>
  );
}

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
    <div className={cn("max-w-2xl space-y-4", align === "center" && "mx-auto text-center")}>
      <p className={cn("text-sm font-semibold tracking-wide uppercase", onDark ? "text-navy-soft" : "text-brand")}>
        {eyebrow}
      </p>
      <h2 className="font-serif text-3xl leading-tight font-semibold tracking-[-0.01em] text-balance md:text-4xl">
        {title}
      </h2>
      {intro && (
        <p className={cn("text-lg text-pretty", onDark ? "text-white/75" : "text-muted-foreground")}>{intro}</p>
      )}
    </div>
  );
}

/** The panda mark with the "Alison Burgess" wordmark in Newsreader (see docs/brand.md). */
export function Logo({ className }: { className?: string }) {
  return (
    <span className={cn("flex items-center gap-2.5", className)}>
      <Image src="/brand/alison-burgess-mark.svg" alt="" width={28} height={28} />
      <span className="font-serif text-lg font-semibold tracking-[-0.01em]">Alison Burgess</span>
    </span>
  );
}

const ctaBase =
  "inline-flex h-11 items-center justify-center gap-2 rounded-lg px-5 text-sm font-medium transition-colors outline-none focus-visible:ring-3 focus-visible:ring-ring/50";

export const ctaStyles = {
  primary: `${ctaBase} bg-navy text-white hover:bg-navy-strong`,
  secondary: `${ctaBase} border border-border bg-background hover:bg-muted`,
  /** For use on the navy sections. */
  light: `${ctaBase} bg-white text-navy hover:bg-white/90`,
  ghostLight: `${ctaBase} border border-white/30 text-white hover:bg-white/10`,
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
