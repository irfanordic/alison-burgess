"use client";

import { motion, MotionConfig } from "motion/react";
import type { ReactNode } from "react";

/**
 * Blur Fade — adapted from Magic UI (magicui.design, MIT licence), found via shoogle.dev.
 * Content arrives from slightly below, out of a soft blur. Used only for the
 * hero's first paint; sections lower down use the CSS `.reveal` class instead
 * (see globals.css), which needs no JavaScript at all.
 *
 * MotionConfig reducedMotion="user" drops the upward slide for visitors who
 * ask for reduced motion; they get a short, gentle fade only.
 */
export function BlurFade({
  children,
  className,
  delay = 0,
  duration = 0.5,
  offset = 12,
}: {
  children: ReactNode;
  className?: string;
  delay?: number;
  duration?: number;
  offset?: number;
}) {
  return (
    <MotionConfig reducedMotion="user">
      <motion.div
        className={className}
        initial={{ opacity: 0, y: offset, filter: "blur(6px)" }}
        animate={{ opacity: 1, y: 0, filter: "blur(0px)" }}
        transition={{ delay: 0.04 + delay, duration, ease: "easeOut" }}
      >
        {children}
      </motion.div>
    </MotionConfig>
  );
}
