import type { ComponentPropsWithoutRef } from "react";
import { cn } from "@/lib/utils";

/**
 * Marquee — adapted from Magic UI (magicui.design, MIT licence), found via shoogle.dev.
 * A strip of content that scrolls sideways forever.
 *
 * Changes from the original: the repeated copies are aria-hidden (so a screen
 * reader reads the list once, not four times), and the animation stops for
 * visitors who ask their device for reduced motion.
 */
export function Marquee({
  className,
  reverse = false,
  pauseOnHover = false,
  repeat = 4,
  children,
  ...props
}: ComponentPropsWithoutRef<"div"> & { reverse?: boolean; pauseOnHover?: boolean; repeat?: number }) {
  return (
    <div {...props} className={cn("group flex gap-(--gap) overflow-hidden p-2 [--duration:40s] [--gap:1rem]", className)}>
      {Array.from({ length: repeat }, (_, i) => (
        <div
          key={i}
          aria-hidden={i > 0 || undefined}
          className={cn(
            "flex shrink-0 animate-marquee flex-row justify-around gap-(--gap) motion-reduce:animate-none",
            pauseOnHover && "group-hover:[animation-play-state:paused]",
            reverse && "[animation-direction:reverse]",
          )}
        >
          {children}
        </div>
      ))}
    </div>
  );
}
