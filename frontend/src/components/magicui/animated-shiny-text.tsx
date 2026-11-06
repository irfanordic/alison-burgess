import type { ComponentPropsWithoutRef, CSSProperties } from "react";
import { cn } from "@/lib/utils";

/**
 * Animated Shiny Text — adapted from Magic UI (magicui.design, MIT licence), found via shoogle.dev.
 * A soft highlight that sweeps across the text every few seconds.
 * The text stays readable at full contrast; only the sheen moves.
 */
export function AnimatedShinyText({
  children,
  className,
  shimmerWidth = 100,
  ...props
}: ComponentPropsWithoutRef<"span"> & { shimmerWidth?: number }) {
  return (
    <span
      style={{ "--shiny-width": `${shimmerWidth}px` } as CSSProperties}
      className={cn(
        "animate-shiny-text bg-size-[var(--shiny-width)_100%] bg-clip-text bg-position-[0_0] bg-no-repeat motion-reduce:animate-none",
        "bg-linear-to-r from-transparent via-brass via-50% to-transparent",
        className,
      )}
      {...props}
    >
      {children}
    </span>
  );
}
