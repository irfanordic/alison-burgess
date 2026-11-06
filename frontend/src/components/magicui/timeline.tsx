"use client";

import { motion, useScroll, useTransform } from "motion/react";
import { useEffect, useRef, useState, type ReactNode } from "react";

/**
 * Timeline — adapted from Aceternity UI (ui.aceternity.com, free components), found via shoogle.dev.
 * Each step's title sticks to the left while you scroll, and a line fills
 * from brass to navy to show how far through the steps you are.
 *
 * Changes from the original: the heading and demo copy are removed (the
 * section supplies its own), it is an ordered list for screen readers, the
 * line is re-measured when the layout changes size, and colours use our palette.
 */
export function Timeline({ steps }: { steps: { title: string; content: ReactNode }[] }) {
  const listRef = useRef<HTMLOListElement>(null);
  const [height, setHeight] = useState(0);

  useEffect(() => {
    const element = listRef.current;
    if (!element) return;
    const observer = new ResizeObserver(([entry]) => setHeight(entry.contentRect.height));
    observer.observe(element);
    return () => observer.disconnect();
  }, []);

  const { scrollYProgress } = useScroll({ target: listRef, offset: ["start 30%", "end 60%"] });
  const lineHeight = useTransform(scrollYProgress, [0, 1], [0, height]);
  const lineOpacity = useTransform(scrollYProgress, [0, 0.1], [0, 1]);

  return (
    <div className="relative">
      <ol ref={listRef} className="relative">
        {steps.map((step, i) => (
          <li key={step.title} className="flex justify-start pt-10 md:gap-10 md:pt-24 md:first:pt-10">
            <div className="sticky top-32 z-10 flex max-w-xs flex-col items-center self-start md:w-full md:flex-row lg:max-w-sm">
              <span className="absolute left-0 flex size-10 items-center justify-center rounded-full border bg-background shadow-sm">
                <span className="font-serif text-sm font-semibold text-navy">{i + 1}</span>
              </span>
              <h3 className="hidden font-serif text-3xl leading-tight font-semibold tracking-[-0.01em] text-balance text-navy/70 md:block md:pl-16 lg:text-4xl">
                {step.title}
              </h3>
            </div>
            <div className="relative w-full pl-16 md:pl-4">
              <h3 className="mb-4 font-serif text-2xl font-semibold tracking-[-0.01em] md:hidden">{step.title}</h3>
              {step.content}
            </div>
          </li>
        ))}
      </ol>
      <div
        aria-hidden
        style={{ height }}
        className="absolute top-0 left-5 w-0.5 -translate-x-1/2 overflow-hidden bg-linear-to-b from-transparent via-border to-transparent mask-[linear-gradient(to_bottom,transparent_0%,black_8%,black_92%,transparent_100%)]"
      >
        <motion.div
          style={{ height: lineHeight, opacity: lineOpacity }}
          className="absolute inset-x-0 top-0 w-0.5 rounded-full bg-linear-to-t from-navy via-brass to-transparent"
        />
      </div>
    </div>
  );
}
