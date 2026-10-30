// Date-only values ("2026-11-04") parse as midnight UTC; format them in UTC or they show a day early in Boston.
export const longDate = new Intl.DateTimeFormat("en-US", { weekday: "short", month: "short", day: "numeric", year: "numeric", timeZone: "UTC" });
export const shortDate = new Intl.DateTimeFormat("en-US", { weekday: "short", month: "short", day: "numeric", timeZone: "UTC" });

export function formatDate(value: string, format: Intl.DateTimeFormat = longDate): string {
  return format.format(new Date(value));
}

/**
 * "3 days overdue" / "today" / "in 2 days", with a color. `days` comes from the API
 * (counted in the firm's time zone), so the browser never has to know what "today" is.
 */
export function countdown(days: number): { text: string; tone: string } {
  if (days < 0) return { text: `${-days} day${days === -1 ? "" : "s"} overdue`, tone: "text-destructive" };
  if (days === 0) return { text: "today", tone: "text-destructive" };
  if (days <= 7) return { text: `in ${days} day${days === 1 ? "" : "s"}`, tone: "text-amber-700 dark:text-amber-400" };
  return { text: `in ${days} days`, tone: "text-muted-foreground" };
}
