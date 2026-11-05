"use client";

import { useCallback, useEffect, useState } from "react";
import { get } from "@/lib/client-api";
import type { PayerType, RunningTimer } from "@/lib/types";

/**
 * Browser event sent whenever this tab starts, changes or stops the timer, so the top bar
 * and the matter page agree without reloading. Detail: the timer, or null.
 */
export const TIMER_EVENT = "ab:timer-changed";

export function announceTimer(timer: RunningTimer | null): void {
  window.dispatchEvent(new CustomEvent<RunningTimer | null>(TIMER_EVENT, { detail: timer }));
}

/** A matter the timer can be started on, or switched to. */
export type TimerMatter = { id: number; reference: string; title: string; payer_type: PayerType };

/** Asks the top-bar timer to open its panel, optionally to switch the timer to another matter. */
export const TIMER_OPEN_EVENT = "ab:timer-open";

export function openTimerPanel(switchTo: TimerMatter | null = null): void {
  window.dispatchEvent(new CustomEvent<TimerMatter | null>(TIMER_OPEN_EVENT, { detail: switchTo }));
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

/** The timer's seconds so far, re-rendering once a second while it runs (frozen while paused). */
export function useElapsedSeconds(timer: RunningTimer | null, startedAt: number): number {
  const running = timer !== null && !timer.paused;
  const [now, setNow] = useState(() => Date.now());

  useEffect(() => {
    if (!running) return;
    const tick = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(tick);
  }, [running]);

  if (!timer) return 0;
  return running ? Math.max(0, Math.floor((now - startedAt) / 1000)) : timer.elapsed_seconds;
}

const TITLE_PREFIX = /^(?:⏸ )?\d+:\d\d · /;

/**
 * Shows "0:42 · Matter · Alison Burgess" in the browser tab while a timer runs, so it's
 * visible from other tabs. Re-applied every tick because Next.js sets the title on navigation.
 */
export function useTimerTitle(elapsedSeconds: number | null, paused: boolean): void {
  const label = elapsedSeconds === null ? null : `${paused ? "⏸ " : ""}${Math.floor(elapsedSeconds / 3600)}:${String(Math.floor((elapsedSeconds % 3600) / 60)).padStart(2, "0")}`;

  useEffect(() => {
    const apply = () => {
      const base = document.title.replace(TITLE_PREFIX, "");
      document.title = label ? `${label} · ${base}` : base;
    };
    apply();
    const again = setInterval(apply, 1000);
    return () => {
      clearInterval(again);
      document.title = document.title.replace(TITLE_PREFIX, "");
    };
  }, [label]);
}
