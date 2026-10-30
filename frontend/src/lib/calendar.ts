/**
 * Calendar arithmetic on date-only strings ("2026-11-04"). Everything is done in
 * UTC on purpose: a date-only value has no time zone, and doing the maths in UTC
 * means no daylight-saving change can turn "add 1 day" into 23 or 25 hours.
 * Weeks start on Sunday, like US calendars.
 */

export type CalendarView = "month" | "week";

function parse(date: string): Date {
  return new Date(`${date}T00:00:00Z`);
}

function format(date: Date): string {
  return date.toISOString().slice(0, 10);
}

export function addDays(date: string, days: number): string {
  const d = parse(date);
  d.setUTCDate(d.getUTCDate() + days);
  return format(d);
}

export function isValidDate(value: string | undefined): value is string {
  return !!value && /^\d{4}-\d{2}-\d{2}$/.test(value) && format(parse(value)) === value;
}

function startOfWeek(date: string): string {
  return addDays(date, -parse(date).getUTCDay());
}

/** Whole weeks covering the month of `date`: 4 to 6 rows of 7 days. */
export function monthGrid(date: string): string[][] {
  const first = `${date.slice(0, 8)}01`;
  const d = parse(first);
  d.setUTCMonth(d.getUTCMonth() + 1, 0); // last day of the month
  const last = format(d);

  const weeks: string[][] = [];
  for (let day = startOfWeek(first); day <= last; day = addDays(day, 7)) {
    weeks.push(Array.from({ length: 7 }, (_, i) => addDays(day, i)));
  }
  return weeks;
}

export function weekDays(date: string): string[] {
  const start = startOfWeek(date);
  return Array.from({ length: 7 }, (_, i) => addDays(start, i));
}

/** The same day one month / one week earlier or later (Jan 31 → Feb 28, not Mar 3). */
export function shift(date: string, view: CalendarView, step: -1 | 1): string {
  if (view === "week") return addDays(date, 7 * step);
  const d = parse(date);
  const day = d.getUTCDate();
  d.setUTCDate(1);
  d.setUTCMonth(d.getUTCMonth() + step);
  const lastDay = new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + 1, 0)).getUTCDate();
  d.setUTCDate(Math.min(day, lastDay));
  return format(d);
}

/** "9:00 AM" from "09:00". */
export function clock(time: string): string {
  const [h, m] = time.split(":").map(Number);
  return `${h % 12 || 12}:${String(m).padStart(2, "0")} ${h < 12 ? "AM" : "PM"}`;
}
