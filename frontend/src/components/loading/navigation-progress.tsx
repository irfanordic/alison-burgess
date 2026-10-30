"use client";

import { usePathname, useSearchParams } from "next/navigation";
import { useEffect, useEffectEvent, useRef, useState, type CSSProperties } from "react";
import { NAVIGATION_START_EVENT, type NavigationStartDetail } from "@/lib/navigation-events";

const SHOW_AFTER_MS = 300; // fast navigations never show the bar
const MIN_VISIBLE_MS = 500; // once shown, stay long enough not to flicker
const GIVE_UP_MS = 15_000; // a cancelled navigation never leaves the bar stuck

type Phase = "idle" | "running" | "finishing";

const BAR_STYLE: Record<Phase, CSSProperties> = {
  idle: { transform: "scaleX(0)", opacity: 0 },
  // Creeps toward 85% and keeps slowing down; it only reaches 100% when the page arrives.
  running: { transform: "scaleX(0.85)", opacity: 1, transition: "transform 8s cubic-bezier(0.1, 0.6, 0.3, 1)" },
  finishing: { transform: "scaleX(1)", opacity: 0, transition: "transform 200ms ease-out, opacity 300ms ease 150ms" },
};

/**
 * A thin brand-colored bar across the top of the window while the next page
 * loads. It starts when Next.js reports a navigation (instrumentation-client.ts)
 * and finishes when the URL changes, which happens once the new page renders.
 */
export function NavigationProgress() {
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const [phase, setPhase] = useState<Phase>("idle");
  const timers = useRef<number[]>([]);
  const inFlight = useRef(false);
  const shownAt = useRef<number | null>(null);

  function later(fn: () => void, ms: number) {
    timers.current.push(window.setTimeout(fn, ms));
  }
  function clearTimers() {
    timers.current.forEach((id) => window.clearTimeout(id));
    timers.current = [];
  }

  const finish = useEffectEvent(() => {
    if (!inFlight.current) return;
    inFlight.current = false;
    clearTimers();
    const started = shownAt.current;
    if (started === null) return; // finished before the bar appeared: nothing to hide
    const wait = Math.max(0, MIN_VISIBLE_MS - (Date.now() - started));
    later(() => setPhase("finishing"), wait);
    later(() => {
      shownAt.current = null;
      setPhase("idle");
    }, wait + 450);
  });

  const start = useEffectEvent((url: string) => {
    const target = new URL(url, window.location.href);
    // Same page, only the #hash differs: nothing to load.
    if (target.pathname === window.location.pathname && target.search === window.location.search) return;
    clearTimers();
    inFlight.current = true;
    if (shownAt.current === null) {
      later(() => {
        shownAt.current = Date.now();
        setPhase("running");
      }, SHOW_AFTER_MS);
    } else {
      // A new navigation while the bar is still on screen (e.g. a redirect right
      // after arriving): restart it from the left instead of sliding backwards.
      setPhase("idle");
      later(() => {
        shownAt.current = Date.now();
        setPhase("running");
      }, 50);
    }
    later(finish, GIVE_UP_MS);
  });

  useEffect(() => {
    const onStart = (event: Event) => start((event as CustomEvent<NavigationStartDetail>).detail.url);
    window.addEventListener(NAVIGATION_START_EVENT, onStart);
    return () => window.removeEventListener(NAVIGATION_START_EVENT, onStart);
  }, []);

  // The URL changed, so the new page has rendered.
  useEffect(() => {
    finish();
  }, [pathname, searchParams]);

  return (
    <div aria-hidden className="pointer-events-none fixed inset-x-0 top-0 z-[100] h-0.5">
      <div className="h-full origin-left bg-brand motion-reduce:transition-none!" style={BAR_STYLE[phase]} />
    </div>
  );
}
