"use client";

import { motion, useMotionTemplate, useMotionValue } from "motion/react";
import { useCallback, type PointerEvent, type ReactNode } from "react";
import { cn } from "@/lib/utils";

/**
 * Magic Card — adapted from Magic UI (magicui.design, MIT licence), found via shoogle.dev.
 * A card whose border and surface light up around the mouse pointer.
 *
 * Changes from the original: only the "gradient" mode is kept, and the
 * next-themes dependency is gone (the marketing site is light-only), so it
 * needs no extra packages. On touch screens it is simply a calm card.
 */
export function MagicCard({
  children,
  className,
  gradientSize = 240,
  gradientColor = "#efe6d6",
  gradientOpacity = 0.7,
  gradientFrom = "var(--color-brass)",
  gradientTo = "var(--color-navy)",
}: {
  children?: ReactNode;
  className?: string;
  gradientSize?: number;
  gradientColor?: string;
  gradientOpacity?: number;
  gradientFrom?: string;
  gradientTo?: string;
}) {
  const mouseX = useMotionValue(-gradientSize);
  const mouseY = useMotionValue(-gradientSize);

  const handlePointerMove = useCallback(
    (e: PointerEvent<HTMLDivElement>) => {
      const rect = e.currentTarget.getBoundingClientRect();
      mouseX.set(e.clientX - rect.left);
      mouseY.set(e.clientY - rect.top);
    },
    [mouseX, mouseY],
  );

  const reset = useCallback(() => {
    mouseX.set(-gradientSize);
    mouseY.set(-gradientSize);
  }, [mouseX, mouseY, gradientSize]);

  const border = useMotionTemplate`
    linear-gradient(var(--color-background) 0 0) padding-box,
    radial-gradient(${gradientSize}px circle at ${mouseX}px ${mouseY}px, ${gradientFrom}, ${gradientTo}, var(--color-border) 100%) border-box`;
  const glow = useMotionTemplate`radial-gradient(${gradientSize}px circle at ${mouseX}px ${mouseY}px, ${gradientColor}, transparent 100%)`;

  return (
    <motion.div
      className={cn("group relative isolate overflow-hidden rounded-[inherit] border border-transparent", className)}
      onPointerMove={handlePointerMove}
      onPointerLeave={reset}
      style={{ background: border }}
    >
      <div className="absolute inset-px z-20 rounded-[inherit] bg-background" />
      <motion.div
        aria-hidden
        className="pointer-events-none absolute inset-px z-30 rounded-[inherit] opacity-0 transition-opacity duration-300 group-hover:opacity-100"
        style={{ background: glow, opacity: gradientOpacity }}
      />
      <div className="relative z-40 h-full">{children}</div>
    </motion.div>
  );
}
