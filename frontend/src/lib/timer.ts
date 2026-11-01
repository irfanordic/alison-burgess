"use client";

import { useCallback, useEffect, useState } from "react";
import { get } from "@/lib/client-api";
import type { RunningTimer } from "@/lib/types";

/**
 * Browser event sent whenever this tab starts or stops the timer, so the top bar
 * and the matter page agree without reloading. Detail: the timer, or null.
 */
export const TIMER_EVENT = "ab:timer-changed";

export function announceTimer(timer: RunningTimer | null): void {
  window.dispatchEvent(new CustomEvent<RunningTimer | null>(TIMER_EVENT, { detail: timer }));
}

/**
 * The current user's running timer, kept in sync with this tab's changes and
 * re-checked whenever the tab comes back into view (it may have been stopped on the phone).
 *
 * `startedAt` is in *this browser's* clock: now minus the server's elapsed seconds.
 * Using the server's started_at directly would be off by however wrong this computer's clock is.
 */
export function useRunningTimer(initial: RunningTimer | null) {
  const [timer, setTimer] = useState(initial);
  const [startedAt, setStartedAt] = useState(() => (initial ? Date.now() - initial.elapsed_seconds * 1000 : 0));

  const apply = useCallback((next: RunningTimer | null) => {
    setTimer(next);
    setStartedAt(next ? Date.now() - next.elapsed_seconds * 1000 : 0);
  }, []);

  useEffect(() => {
    const onChange = (event: Event) => apply((event as CustomEvent<RunningTimer | null>).detail);
    const onVisible = async () => {
      if (document.visibilityState !== "visible") return;
      const result = await get<{ data: RunningTimer | null }>("/api/timer");
      if (result.ok) apply(result.data.data);
    };

    window.addEventListener(TIMER_EVENT, onChange);
    document.addEventListener("visibilitychange", onVisible);
    return () => {
      window.removeEventListener(TIMER_EVENT, onChange);
      document.removeEventListener("visibilitychange", onVisible);
    };
  }, [apply]);

  return { timer, startedAt, apply };
}

/** Seconds since `startedAt`, re-rendering once a second while `running`. */
export function useElapsedSeconds(startedAt: number, running: boolean): number {
  const [now, setNow] = useState(() => Date.now());

  useEffect(() => {
    if (!running) return;
    const tick = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(tick);
  }, [running]);

  return running ? Math.max(0, Math.floor((now - startedAt) / 1000)) : 0;
}
