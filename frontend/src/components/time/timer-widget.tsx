"use client";

import { Pause, Play, Square, Trash2 } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useRef, useState, type FormEvent } from "react";
import { confirmDialog } from "@/components/confirm-dialog";
import { FormError } from "@/components/form";
import { Spinner } from "@/components/loading/spinner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { send } from "@/lib/client-api";
import { allowsBillableTime, billableByDefault } from "@/lib/matters";
import { formatElapsed, formatHours, parseDuration, roundSeconds } from "@/lib/time";
import { announceTimer, TIMER_OPEN_EVENT, useElapsedSeconds, useRunningTimer, useTimerTitle, type TimerMatter } from "@/lib/timer";
import type { RunningTimer, TimeEntry, TimeRounding } from "@/lib/types";
import { MatterPicker, type PickedMatter } from "./matter-picker";

type Notice = { text: string; href?: string };

const ROUNDING_WORDS: Record<TimeRounding, string> = { up: "rounded up", nearest: "rounded to the nearest 6 minutes", down: "rounded down" };

/**
 * The timer in the top bar, on every page. Idle: "Start timer" with a matter search.
 * Running: the time so far; its panel saves the description as you type, pauses,
 * corrects the time, and stops (asking what the work was — it goes on the bill).
 * Other pages open it with openTimerPanel(), e.g. to switch the timer to their matter.
 */
export function TimerWidget({ initial }: { initial: RunningTimer | null }) {
  const router = useRouter();
  const { timer, startedAt } = useRunningTimer(initial);
  const elapsed = useElapsedSeconds(timer, startedAt);
  useTimerTitle(timer ? elapsed : null, timer?.paused ?? false);
  const [open, setOpen] = useState(false);
  const [switchTo, setSwitchTo] = useState<TimerMatter | null>(null);
  const [notice, setNotice] = useState<Notice | null>(null);
  const panel = useRef<HTMLDivElement>(null);

  function close() {
    setOpen(false);
    setSwitchTo(null);
  }

  // Other parts of the page ask the panel to open ("Switch timer here" on a matter).
  useEffect(() => {
    const onOpen = (event: Event) => {
      setSwitchTo((event as CustomEvent<TimerMatter | null>).detail);
      setOpen(true);
    };
    window.addEventListener(TIMER_OPEN_EVENT, onOpen);
    return () => window.removeEventListener(TIMER_OPEN_EVENT, onOpen);
  }, []);

  // Close on Escape or a click outside the panel.
  useEffect(() => {
    if (!open) return;
    const onKey = (event: KeyboardEvent) => event.key === "Escape" && close();
    const onClick = (event: MouseEvent) => !panel.current?.contains(event.target as Node) && close();
    document.addEventListener("keydown", onKey);
    document.addEventListener("mousedown", onClick);
    return () => {
      document.removeEventListener("keydown", onKey);
      document.removeEventListener("mousedown", onClick);
    };
  }, [open]);

  // The confirmation fades after a few seconds.
  useEffect(() => {
    if (!notice) return;
    const hide = setTimeout(() => setNotice(null), 8000);
    return () => clearTimeout(hide);
  }, [notice]);

  function done(next: Notice) {
    close();
    setNotice(next);
    router.refresh(); // the matter's time list and totals now include the change
  }

  const label = timer
    ? `Timer ${timer.paused ? "paused" : "running"} on ${timer.matter.reference}: ${formatElapsed(elapsed)}. Open to ${timer.paused ? "resume or stop" : "pause or stop"}.`
    : "Start a timer";

  return (
    <div ref={panel} className="relative">
      <Button
        variant="outline"
        className="h-9 gap-2 px-2.5"
        aria-expanded={open}
        aria-label={label}
        onClick={() => (open ? close() : setOpen(true))}
      >
        {timer ? (
          <>
            <span className={timer.paused ? "size-2 rounded-full bg-amber-500" : "size-2 animate-pulse rounded-full bg-red-600"} aria-hidden />
            <span className="font-mono tabular-nums">{formatElapsed(elapsed)}</span>
            <span className="hidden text-xs text-muted-foreground sm:inline">{timer.paused ? "Paused" : timer.matter.reference}</span>
          </>
        ) : (
          <>
            <Play />
            <span className="hidden sm:inline">Start timer</span>
          </>
        )}
      </Button>

      {open && (
        <div className="absolute right-0 top-full z-50 mt-2 w-[min(24rem,calc(100vw-2rem))] space-y-3 rounded-lg border bg-popover p-4 text-sm shadow-lg">
          {timer ? (
            <RunningPanel
              // Remount for a different timer, so its description box starts fresh.
              key={timer.id}
              timer={timer}
              elapsed={elapsed}
              switchTo={switchTo && switchTo.id !== timer.matter.id ? switchTo : null}
              onClose={close}
              onDone={done}
            />
          ) : (
            <StartPanel initialMatter={switchTo} onDone={done} />
          )}
        </div>
      )}

      {/* Always in the page, so screen readers announce what's put in it. */}
      <div role="status" aria-live="polite" className={notice ? "absolute right-0 top-full z-40 mt-2 w-max max-w-[min(22rem,calc(100vw-2rem))] rounded-lg border bg-popover px-3 py-2 text-sm shadow-lg" : "sr-only"}>
        {notice && !open && (
          <>
            {notice.text}
            {notice.href && (
              <Link href={notice.href} className="ml-2 underline underline-offset-4" onClick={() => setNotice(null)}>
                View
              </Link>
            )}
          </>
        )}
      </div>
    </div>
  );
}

/** No timer yet: pick a matter (and optionally what you're doing) and start. */
function StartPanel({ initialMatter, onDone }: { initialMatter: TimerMatter | null; onDone: (notice: Notice) => void }) {
  const [matter, setMatter] = useState<PickedMatter | null>(initialMatter);
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  async function start(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!matter) {
      setErrors({ matter_id: ["Choose the matter you’re working on."] });
      return;
    }
    const description = String(new FormData(event.currentTarget).get("description") ?? "").trim();
    setPending(true);
    setMessage(null);
    setErrors({});
    const result = await send<{ data: RunningTimer }>("POST", "/api/timer", { matter_id: matter.id, ...(description ? { description } : {}) });
    setPending(false);
    if (!result.ok) {
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      return;
    }
    announceTimer(result.data.data);
    onDone({ text: `Timer started on ${matter.reference}.` });
  }

  return (
    <form method="post" onSubmit={start} className="space-y-3">
      <FormError message={message} />
      <MatterPicker value={matter} onChange={setMatter} error={errors.matter_id} autoFocus />
      <div className="grid gap-1.5">
        <Label htmlFor="timer-new-description">What are you working on? (optional)</Label>
        <Input id="timer-new-description" name="description" placeholder="You can fill this in when you stop" className="h-9" maxLength={1000} />
      </div>
      <Button type="submit" disabled={pending} className="h-9">
        {pending ? <Spinner /> : <Play />}
        Start timer
      </Button>
    </form>
  );
}

type RunningProps = {
  timer: RunningTimer;
  elapsed: number;
  /** Set when another matter asked for the timer: stopping then starts it there. */
  switchTo: TimerMatter | null;
  onClose: () => void;
  onDone: (notice: Notice) => void;
};

function RunningPanel({ timer, elapsed, switchTo, onClose, onDone }: RunningProps) {
  const [description, setDescription] = useState(timer.description ?? "");
  const [saved, setSaved] = useState<"saved" | "saving" | null>(null);
  const [billable, setBillable] = useState(billableByDefault(timer.matter.payer_type));
  const [correcting, setCorrecting] = useState(false);
  const [pending, setPending] = useState<"stop" | "discard" | "pause" | "correct" | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const canBill = allowsBillableTime(timer.matter.payer_type);
  const lastSaved = useRef(timer.description ?? "");
  const latest = useRef(description);
  useEffect(() => {
    latest.current = description;
  }, [description]);

  // Save the description as it's typed (after a pause in typing), so nothing is lost if the panel closes.
  useEffect(() => {
    if (description === lastSaved.current) return;
    const save = setTimeout(async () => {
      setSaved("saving");
      const result = await send<{ data: RunningTimer }>("PUT", "/api/timer", { description });
      if (result.ok) {
        lastSaved.current = description;
        setSaved("saved");
      } else {
        setSaved(null);
      }
    }, 600);
    return () => clearTimeout(save);
  }, [description]);

  // Closing mid-typing: save what's there (fire-and-forget).
  useEffect(
    () => () => {
      if (latest.current !== lastSaved.current) void send("PUT", "/api/timer", { description: latest.current });
    },
    [],
  );

  async function change(body: Record<string, unknown>, kind: "pause" | "correct"): Promise<boolean> {
    setPending(kind);
    setMessage(null);
    setErrors({});
    const result = await send<{ data: RunningTimer }>("PUT", "/api/timer", body);
    setPending(null);
    if (!result.ok) {
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      return false;
    }
    announceTimer(result.data.data);
    return true;
  }

  async function correct(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    event.stopPropagation();
    const minutes = parseDuration(String(new FormData(event.currentTarget).get("elapsed") ?? ""));
    if (minutes === null) {
      setErrors({ elapsed_seconds: ["Enter the time like 0:45 or 1.5."] });
      return;
    }
    if (await change({ elapsed_seconds: minutes * 60 }, "correct")) setCorrecting(false);
  }

  async function stop(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setPending("stop");
    setMessage(null);
    setErrors({});
    lastSaved.current = description; // sent with the stop, so the closing save isn't needed
    const result = await send<{ data: TimeEntry }>("POST", "/api/timer/stop", { description, ...(canBill ? { billable } : {}) });
    if (!result.ok) {
      setPending(null);
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      // 409: already stopped elsewhere. Forget it here too.
      if (result.status === 409) announceTimer(null);
      // Left on for over a day: open the correction right away.
      if (result.status === 422 && !result.errors.description) setCorrecting(true);
      return;
    }

    const logged = `Logged ${result.data.data.hours} h on ${timer.matter.reference}`;
    if (!switchTo) {
      setPending(null);
      announceTimer(null);
      onDone({ text: `${logged}.`, href: `/matters/${timer.matter.id}` });
      return;
    }

    const started = await send<{ data: RunningTimer }>("POST", "/api/timer", { matter_id: switchTo.id });
    setPending(null);
    announceTimer(started.ok ? started.data.data : null);
    onDone(started.ok ? { text: `${logged}. Now timing ${switchTo.reference}.` } : { text: `${logged}, but the new timer didn’t start: ${started.message}` });
  }

  async function discard() {
    if (!(await confirmDialog({ title: "Discard this timer?", description: "The time won’t be logged.", confirmLabel: "Discard", destructive: true }))) return;
    setPending("discard");
    const result = await send("DELETE", "/api/timer");
    setPending(null);
    if (!result.ok) {
      setMessage(result.message);
      return;
    }
    announceTimer(null);
    onClose();
  }

  const preview = roundSeconds(elapsed, timer.rounding);

  return (
    <>
      <div>
        <p className="text-xs text-muted-foreground">{switchTo ? "First, log the time on" : timer.paused ? "Paused on" : "Timing work on"}</p>
        <Link href={`/matters/${timer.matter.id}`} className="font-medium hover:underline" onClick={onClose}>
          {timer.matter.reference} · {timer.matter.title}
        </Link>
        {switchTo && (
          <p className="mt-1 text-xs text-muted-foreground">
            Then the timer starts on <span className="font-medium text-foreground">{switchTo.reference} · {switchTo.title}</span>.
          </p>
        )}
      </div>

      <FormError message={message} />

      {/* Time so far, with a way to fix it: "I forgot to start it 20 minutes ago". */}
      <div className="flex flex-wrap items-center justify-between gap-2 rounded-md bg-muted/50 px-3 py-2">
        <span>
          <span className="font-mono tabular-nums">{formatElapsed(elapsed)}</span>
          <span className="text-muted-foreground">
            {" "}
            → logs <strong className="text-foreground">{formatHours(preview)} h</strong> ({ROUNDING_WORDS[timer.rounding]})
          </span>
        </span>
        {!correcting && (
          <button type="button" className="text-xs text-muted-foreground underline underline-offset-4 hover:text-foreground" onClick={() => setCorrecting(true)}>
            Correct time
          </button>
        )}
      </div>
      {correcting && (
        <form method="post" onSubmit={correct} className="flex flex-wrap items-end gap-2">
          <div className="grid gap-1.5">
            <Label htmlFor="timer-elapsed">Time so far</Label>
            <Input
              id="timer-elapsed"
              name="elapsed"
              inputMode="decimal"
              defaultValue={formatElapsed(elapsed).slice(0, -3)}
              placeholder="0:45"
              className="h-9 w-24"
              autoFocus
              aria-invalid={errors.elapsed_seconds ? true : undefined}
              aria-describedby={errors.elapsed_seconds ? "timer-elapsed-error" : "timer-elapsed-hint"}
            />
          </div>
          <Button type="submit" variant="outline" className="h-9" disabled={pending !== null}>
            {pending === "correct" && <Spinner />}
            Save
          </Button>
          <Button type="button" variant="ghost" className="h-9" onClick={() => setCorrecting(false)}>
            Cancel
          </Button>
          {errors.elapsed_seconds ? (
            <p id="timer-elapsed-error" className="w-full text-sm text-destructive">
              {errors.elapsed_seconds[0]}
            </p>
          ) : (
            <p id="timer-elapsed-hint" className="w-full text-xs text-muted-foreground">
              Hours and minutes (1:20) or hours (1.3). It keeps counting from there.
            </p>
          )}
        </form>
      )}

      <form method="post" onSubmit={stop} className="space-y-3">
        <div className="grid gap-1.5">
          <div className="flex items-baseline justify-between gap-2">
            <Label htmlFor="timer-description">What did you work on?</Label>
            <span className="text-xs text-muted-foreground" aria-live="polite">
              {saved === "saving" ? "Saving…" : saved === "saved" ? "Saved" : ""}
            </span>
          </div>
          <Input
            id="timer-description"
            name="description"
            value={description}
            onChange={(event) => setDescription(event.target.value)}
            placeholder="Shown on the client’s bill"
            className="h-9"
            autoFocus={!correcting}
            maxLength={1000}
            aria-invalid={errors.description ? true : undefined}
            aria-describedby={errors.description ? "timer-description-error" : undefined}
          />
          {errors.description && (
            <p id="timer-description-error" className="text-sm text-destructive">
              {errors.description[0]}
            </p>
          )}
        </div>

        <label className="flex items-center gap-2">
          <input type="checkbox" checked={canBill && billable} disabled={!canBill} onChange={(event) => setBillable(event.target.checked)} className="size-4 accent-primary" />
          Billable
          {!canBill && <span className="text-xs text-muted-foreground">(pro bono matters are never billed)</span>}
        </label>

        <div className="flex flex-wrap gap-2">
          <Button type="submit" disabled={pending !== null} className="h-9">
            {pending === "stop" ? <Spinner /> : <Square />}
            {switchTo ? "Stop & switch" : "Stop & log time"}
          </Button>
          {!switchTo && (
            <Button type="button" variant="outline" disabled={pending !== null} className="h-9" onClick={() => void change({ paused: !timer.paused }, "pause")}>
              {pending === "pause" ? <Spinner /> : timer.paused ? <Play /> : <Pause />}
              {timer.paused ? "Resume" : "Pause"}
            </Button>
          )}
          <Button type="button" variant="ghost" disabled={pending !== null} className="h-9" onClick={() => void discard()}>
            {pending === "discard" ? <Spinner /> : <Trash2 />}
            Discard
          </Button>
        </div>
      </form>
    </>
  );
}
