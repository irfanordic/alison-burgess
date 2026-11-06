"use client";

import { motion, useReducedMotion } from "motion/react";
import { useCallback, useEffect, useId, useRef, useState, type ComponentPropsWithoutRef } from "react";
import { cn } from "@/lib/utils";

/**
 * Animated Grid Pattern — adapted from Magic UI (magicui.design, MIT licence), found via shoogle.dev.
 * A faint grid where a few squares slowly light up and fade. Squares take the
 * text colour (`currentColor`), the lines take `stroke-*`. Reduced-motion
 * visitors get the still grid without the flickering squares.
 */
export function AnimatedGridPattern({
  width = 40,
  height = 40,
  x = -1,
  y = -1,
  numSquares = 50,
  className,
  maxOpacity = 0.5,
  duration = 4,
  repeatDelay = 0.5,
  ...props
}: ComponentPropsWithoutRef<"svg"> & {
  width?: number;
  height?: number;
  x?: number;
  y?: number;
  numSquares?: number;
  maxOpacity?: number;
  duration?: number;
  repeatDelay?: number;
}) {
  const id = useId();
  const reduceMotion = useReducedMotion();
  const containerRef = useRef<SVGSVGElement | null>(null);
  const sizeRef = useRef({ width: 0, height: 0 });
  const [squares, setSquares] = useState<{ id: number; pos: [number, number]; iteration: number }[]>([]);

  const randomPos = useCallback(
    (): [number, number] => [
      Math.floor((Math.random() * sizeRef.current.width) / width),
      Math.floor((Math.random() * sizeRef.current.height) / height),
    ],
    [height, width],
  );

  const updateSquarePosition = useCallback(
    (squareId: number) => {
      setSquares((current) => {
        const square = current[squareId];
        if (!square) return current;
        const next = current.slice();
        next[squareId] = { ...square, pos: randomPos(), iteration: square.iteration + 1 };
        return next;
      });
    },
    [randomPos],
  );

  // Squares are (re)scattered whenever the element's size changes. Doing it in
  // the ResizeObserver callback, rather than in an effect that watches a size
  // state, avoids an extra render pass (the react-hooks/set-state-in-effect rule).
  useEffect(() => {
    const element = containerRef.current;
    if (!element || reduceMotion) return;
    const observer = new ResizeObserver(([entry]) => {
      const { width: w, height: h } = entry.contentRect;
      if (w === sizeRef.current.width && h === sizeRef.current.height) return;
      sizeRef.current = { width: w, height: h };
      setSquares(Array.from({ length: numSquares }, (_, i) => ({ id: i, pos: randomPos(), iteration: 0 })));
    });
    observer.observe(element);
    return () => observer.disconnect();
  }, [numSquares, randomPos, reduceMotion]);

  return (
    <svg
      ref={containerRef}
      aria-hidden
      className={cn("pointer-events-none absolute inset-0 h-full w-full fill-transparent", className)}
      {...props}
    >
      <defs>
        <pattern id={id} width={width} height={height} patternUnits="userSpaceOnUse" x={x} y={y}>
          <path d={`M.5 ${height}V.5H${width}`} fill="none" />
        </pattern>
      </defs>
      <rect width="100%" height="100%" fill={`url(#${id})`} />
      <svg x={x} y={y} className="overflow-visible">
        {squares.map(({ pos: [sx, sy], id: squareId, iteration }, index) => (
          <motion.rect
            key={`${squareId}-${iteration}`}
            initial={{ opacity: 0 }}
            animate={{ opacity: maxOpacity }}
            transition={{ duration, repeat: 1, delay: index * 0.1, repeatType: "reverse", repeatDelay }}
            onAnimationComplete={() => updateSquarePosition(squareId)}
            width={width - 1}
            height={height - 1}
            x={sx * width + 1}
            y={sy * height + 1}
            fill="currentColor"
            strokeWidth="0"
          />
        ))}
      </svg>
    </svg>
  );
}
