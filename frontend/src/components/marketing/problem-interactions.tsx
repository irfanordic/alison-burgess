"use client";

import { Component, Layers } from "lucide-react";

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
