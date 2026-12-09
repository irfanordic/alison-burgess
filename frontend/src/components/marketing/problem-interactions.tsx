"use client";

import { Component, Layers } from "lucide-react";
import { useEffect, useRef, type ReactNode } from "react";

export function ProblemMosaic({ children }: { children: ReactNode }) {
  const container = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!container.current || !("IntersectionObserver" in window)) return;

    const observer = new IntersectionObserver((entries) => {
      for (const { target, isIntersecting } of entries) {
        if (isIntersecting) {
          target.classList.add("problem-enter");
          observer.unobserve(target);
        }
      }
    });

    container.current.querySelectorAll(":scope > header, :scope > ul > li").forEach((item) => observer.observe(item));
    return () => observer.disconnect();
  }, []);

  return <div ref={container} className="mx-auto max-w-7xl px-4 md:px-8 xl:px-16">{children}</div>;
}

export function ProblemDisclosure({
  variant,
  title,
  description,
}: {
  variant: "layers" | "component";
  title: string;
  description: string;
}) {
  const compact = variant === "layers";

  return (
    <details
      className={`problem-disclosure ${compact ? "problem-disclosure-compact" : ""}`}
      onPointerEnter={(event) => {
        if (event.pointerType === "mouse") event.currentTarget.open = true;
      }}
      onPointerLeave={(event) => {
        if (event.pointerType === "mouse" && !event.currentTarget.matches(":has(:focus-visible)")) {
          event.currentTarget.open = false;
        }
      }}
      onKeyDown={(event) => {
        if (event.key === "Escape") event.currentTarget.open = false;
      }}
    >
      <summary>
        {compact ? (
          <Layers aria-hidden className="size-9" strokeWidth={1.25} />
        ) : (
          <Component aria-hidden className="size-14" strokeWidth={1} />
        )}
        <span className={compact ? "sr-only" : "mt-2 font-medium tracking-tight"}>{title}</span>
      </summary>
      <div className="problem-description text-sm text-muted-foreground">
        {compact && <p aria-hidden className="mb-1 font-medium tracking-tight text-foreground">{title}</p>}
        <p>{description}</p>
      </div>
    </details>
  );
}
