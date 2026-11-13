import Image from "next/image";
import Link from "next/link";
import type { ReactNode } from "react";
import { buttonVariants } from "@/components/ui/button";
import { cn } from "@/lib/utils";

/**
 * Building blocks shared by every marketing section, so spacing, widths and
 * headings stay consistent. Change them here and every section follows.
 */

export function Container({ className, children }: { className?: string; children: ReactNode }) {
  return <div className={cn("mx-auto w-full max-w-7xl px-5 sm:px-8 lg:px-12", className)}>{children}</div>;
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
    <section id={id} className={cn("scroll-mt-16 border-b py-16 sm:py-20 lg:py-28", tones[tone], className)}>
      <Container>{children}</Container>
    </section>
  );
}

export function SectionHeading({
  title,
  intro,
  align = "center",
  onDark = false,
}: {
  title: ReactNode;
  intro?: ReactNode;
  align?: "center" | "left";
  onDark?: boolean;
}) {
  return (
    <div className={cn("max-w-3xl space-y-4", align === "center" && "mx-auto text-center")}>
      <h2 className="font-serif text-4xl leading-[1.03] font-medium tracking-[-0.04em] text-balance sm:text-5xl lg:text-6xl">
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
      <span className="font-serif text-xl font-semibold tracking-[-0.01em]">Alison Burgess</span>
    </span>
  );
}

export const ctaStyles = {
  primary: "bg-navy text-white hover:bg-navy-strong",
  secondary: "border border-border bg-background hover:bg-muted",
  /** For use on the navy sections. */
  light: "bg-white text-navy! hover:bg-white/90",
  ghostLight: "border border-white/30 bg-transparent text-white hover:bg-white/10 hover:text-white",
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
  const className = buttonVariants({
    variant: variant === "secondary" || variant === "ghostLight" ? "outline" : "default",
    className: cn("h-11 gap-2 rounded-full px-5", ctaStyles[variant]),
  });

  if (href.startsWith("#")) {
    return <a href={href} className={className}>{children}</a>;
  }

  return <Link href={href} className={className}>{children}</Link>;
}
