"use client";

import { useEffect, useRef } from "react";
import { createWorkflowPainter, sceneDuration, sceneHeight, sceneWidth } from "./cta-workflow-scene";

export function CtaWorkflowArt() {
  const canvasRef = useRef<HTMLCanvasElement>(null);

  useEffect(() => {
    const canvas = canvasRef.current;
    const context = canvas?.getContext("2d");
    if (!canvas || !context || !window.Path2D) return;

    const paint = createWorkflowPainter(context);
    const motion = window.matchMedia("(prefers-reduced-motion: reduce)");
    let elapsed = 0;
    let frame: number | undefined;
    let visibility: IntersectionObserver | undefined;

    const resize = () => {
      const scale = Math.min(window.devicePixelRatio || 1, 2);
      canvas.width = Math.max(1, Math.round(canvas.clientWidth * scale));
      canvas.height = Math.max(1, Math.round(canvas.clientHeight * scale));
      context.setTransform(canvas.width / sceneWidth, 0, 0, canvas.height / sceneHeight, 0, 0);
      paint(elapsed);
    };

    const finish = () => {
      visibility?.disconnect();
      if (frame !== undefined) window.cancelAnimationFrame(frame);
      elapsed = sceneDuration;
      paint(elapsed);
    };

    if (motion.matches || !window.IntersectionObserver) {
      elapsed = sceneDuration;
    } else {
      visibility = new IntersectionObserver(([entry]) => {
        if (!entry.isIntersecting) return;
        visibility?.disconnect();
        const started = performance.now();
        function grow(now: number) {
          elapsed = Math.min(sceneDuration, now - started);
          paint(elapsed);
          if (elapsed < sceneDuration) frame = window.requestAnimationFrame(grow);
        }
        frame = window.requestAnimationFrame(grow);
      }, { threshold: 0.2 });
      visibility.observe(canvas);
    }

    const handleMotion = (event: MediaQueryListEvent) => {
      if (event.matches) finish();
    };
    motion.addEventListener("change", handleMotion);
    const size = window.ResizeObserver && new ResizeObserver(resize);
    size?.observe(canvas);
    window.addEventListener("resize", resize);
    resize();

    return () => {
      visibility?.disconnect();
      size?.disconnect();
      if (frame !== undefined) window.cancelAnimationFrame(frame);
      window.removeEventListener("resize", resize);
      motion.removeEventListener("change", handleMotion);
    };
  }, []);

  return (
    <canvas
      ref={canvasRef}
      width={sceneWidth}
      height={sceneHeight}
      aria-hidden="true"
      className="pointer-events-none mx-auto mt-7 block aspect-[45/14] h-auto w-full max-w-5xl sm:mt-11"
    />
  );
}
