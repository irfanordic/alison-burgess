import type { TimeEntry, TimeRounding } from "./types";

// Display helpers for time and money. The API does the real maths (rounding, amounts);
// these only turn what people type into minutes, and numbers into text.

/**
 * What someone types for a duration → whole minutes, or null if it isn't one.
 * Accepts decimal hours the way lawyers write them ("1.3", ".5") and clock style ("1:20").
 * The server then rounds to its 6-minute steps.
 */
export function parseDuration(input: string): number | null {
  const value = input.trim();

  const clock = /^(\d{1,2}):([0-5]\d)$/.exec(value);
  if (clock) return positive(Number(clock[1]) * 60 + Number(clock[2]));

  if (/^(\d{1,2}(\.\d*)?|\.\d+)$/.test(value)) return positive(Math.round(Number(value) * 60));

  return null;
}

function positive(minutes: number): number | null {
  return minutes > 0 ? minutes : null;
}

/** A running timer's elapsed seconds → "0:07:05". */
export function formatElapsed(totalSeconds: number): string {
  const seconds = Math.max(0, Math.floor(totalSeconds));
  const h = Math.floor(seconds / 3600);
  const m = Math.floor((seconds % 3600) / 60);
  const s = seconds % 60;
  return `${h}:${String(m).padStart(2, "0")}:${String(s).padStart(2, "0")}`;
}

/**
 * What a running timer will log: seconds → minutes in 6-minute steps, never less than one.
 * A copy of the API's BillableTime::roundSeconds, only to *preview* it; the API decides.
 */
export function roundSeconds(seconds: number, rounding: TimeRounding): number {
  const step = 6 * 60;
  const steps = rounding === "up" ? Math.ceil(seconds / step) : rounding === "nearest" ? Math.floor((seconds + step / 2) / step) : Math.floor(seconds / step);
  return Math.max(1, steps) * 6;
}

/** 78 minutes → "1.3" (tenths of an hour, the way lawyers write it). */
export function formatHours(minutes: number): string {
  const tenths = Math.floor(minutes / 6);
  return `${Math.floor(tenths / 10)}.${tenths % 10}`;
}

const dollars = new Intl.NumberFormat("en-US", { style: "currency", currency: "USD" });

/** Integer cents → "$1,234.50". Money stays in cents everywhere except on screen. */
export function formatMoney(cents: number): string {
  return dollars.format(cents / 100);
}

/** "250" or "250.50" typed in a rate box → cents, or null. Done on the string, so no float rounding. */
export function parseMoney(input: string): number | null {
  const match = /^\$?\s*(\d{1,6})(?:\.(\d{1,2}))?$/.exec(input.trim().replaceAll(",", ""));
  if (!match) return null;
  return Number(match[1]) * 100 + Number((match[2] ?? "").padEnd(2, "0"));
}

/** Cents → the plain number shown in an editable rate box: 25000 → "250", 12550 → "125.50". */
export function centsToInput(cents: number): string {
  return cents % 100 === 0 ? String(cents / 100) : (cents / 100).toFixed(2);
}

/** Monday of the week containing a "YYYY-MM-DD" date, and moving by whole weeks. Pure date maths in UTC. */
export function weekStart(date: string): string {
  const d = new Date(`${date}T00:00:00Z`);
  const day = (d.getUTCDay() + 6) % 7; // Monday = 0
  d.setUTCDate(d.getUTCDate() - day);
  return d.toISOString().slice(0, 10);
}

export function addDays(date: string, days: number): string {
  const d = new Date(`${date}T00:00:00Z`);
  d.setUTCDate(d.getUTCDate() + days);
  return d.toISOString().slice(0, 10);
}

/**
 * Totals for the entries on screen, so they update as entries are added or edited.
 * Adds whole minutes and the API's whole-cent amounts per entry, so nothing drifts.
 * `amountCents` is null when the viewer isn't sent amounts (no billing access).
 */
export function sumEntries(entries: TimeEntry[]): { hours: string; billableHours: string; amountCents: number | null } {
  const billable = entries.filter((e) => e.billable);
  const tenths = (list: TimeEntry[]) => list.reduce((total, e) => total + e.minutes, 0) / 6;
  const hours = (t: number) => `${Math.floor(t / 10)}.${Math.round(t % 10)}`;
  return {
    hours: hours(tenths(entries)),
    billableHours: hours(tenths(billable)),
    amountCents: billable.every((e) => e.amount_cents !== undefined) ? billable.reduce((total, e) => total + (e.amount_cents ?? 0), 0) : null,
  };
}
