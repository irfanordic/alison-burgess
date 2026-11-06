"use client";

import { useInView, useMotionValue, useReducedMotion, useSpring } from "motion/react";
import { useEffect, useRef, type ComponentPropsWithoutRef } from "react";
import { cn } from "@/lib/utils";

/**
 * Number Ticker — adapted from Magic UI (magicui.design, MIT licence), found via shoogle.dev.
 * Counts from `from` to `value` the first time it scrolls into view.
 *
 * Changes from the original: screen readers hear only the final number (the
 * counting digits are aria-hidden), and reduced-motion visitors see the final
 * number straight away.
 */
export function NumberTicker({
  value,
  from = 0,
  delay = 0,
  className,
  ...props
}: ComponentPropsWithoutRef<"span"> & { value: number; from?: number; delay?: number }) {
  const ref = useRef<HTMLSpanElement>(null);
  const reduceMotion = useReducedMotion();
  const motionValue = useMotionValue(from);
  const springValue = useSpring(motionValue, { damping: 60, stiffness: 100 });
  const isInView = useInView(ref, { once: true, margin: "0px" });

  useEffect(() => {
    if (!isInView) return;
    if (reduceMotion) {
      if (ref.current) ref.current.textContent = String(value);
      return;
    }
    const timer = setTimeout(() => motionValue.set(value), delay * 1000);
    return () => clearTimeout(timer);
  }, [motionValue, isInView, delay, value, reduceMotion]);

  useEffect(
    () =>
      springValue.on("change", (latest) => {
        if (ref.current) ref.current.textContent = String(Math.round(latest));
      }),
    [springValue],
  );

  return (
    <span className={cn("inline-block tabular-nums", className)} {...props}>
      <span ref={ref} aria-hidden>
        {from}
      </span>
      <span className="sr-only">{value}</span>
    </span>
  );
}
