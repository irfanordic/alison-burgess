"use client";

import { ArrowRightLeft, Play } from "lucide-react";
import { useState } from "react";
import { Spinner } from "@/components/loading/spinner";
import { Button } from "@/components/ui/button";
import { send } from "@/lib/client-api";
import { announceTimer, openTimerPanel, useRunningTimer, type TimerMatter } from "@/lib/timer";
import type { RunningTimer } from "@/lib/types";

type Props = { matter: TimerMatter; initialTimer: RunningTimer | null };

/**
 * One click to time this matter. If the timer is already on it, opens the top-bar panel;
 * if it's on another matter, offers to switch (the panel logs that time first).
 */
export function StartTimerButton({ matter, initialTimer }: Props) {
  const { timer } = useRunningTimer(initialTimer);
  const [starting, setStarting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function start() {
    setStarting(true);
    setError(null);
    const result = await send<{ data: RunningTimer }>("POST", "/api/timer", { matter_id: matter.id });
    setStarting(false);
    if (!result.ok) {
      setError(result.message);
      return;
    }
    announceTimer(result.data.data);
  }

  if (timer?.matter.id === matter.id) {
    return (
      <Button variant="outline" className="h-9" onClick={() => openTimerPanel()}>
        <span className={timer.paused ? "size-2 rounded-full bg-amber-500" : "size-2 animate-pulse rounded-full bg-red-600"} aria-hidden />
        {timer.paused ? "Timer paused" : "Timer running"}
      </Button>
    );
  }

  if (timer) {
    return (
      <Button variant="outline" className="h-9" onClick={() => openTimerPanel(matter)} title={`Your timer is on ${timer.matter.reference}`}>
        <ArrowRightLeft />
        Switch timer here
      </Button>
    );
  }

  return (
    <span className="inline-flex flex-col items-end gap-1">
      <Button className="h-9" onClick={() => void start()} disabled={starting}>
        {starting ? <Spinner /> : <Play />}
        Start timer
      </Button>
      {error && (
        <span role="alert" className="text-xs text-destructive">
          {error}
        </span>
      )}
    </span>
  );
}
