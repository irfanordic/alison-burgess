import type { Deadline, Task } from "./types";

/** The tabs on a matter page, in order. The value is what shows in the URL (`?tab=tasks`). */
export const MATTER_TABS = ["deadlines", "tasks", "time", "documents", "emails", "people"] as const;
export type MatterTab = (typeof MATTER_TABS)[number];

// Sections that used to be their own card now live inside a tab: old links still land in the right place.
const ALIASES: Record<string, MatterTab> = { hearings: "deadlines", billing: "time" };

/** Which tab to open for a `?tab=` value. Anything unknown opens Deadlines, the most urgent one. */
export function matterTabFrom(value: string | string[] | null | undefined): MatterTab {
  const raw = Array.isArray(value) ? value[0] : value;
  if (!raw) return "deadlines";
  if ((MATTER_TABS as readonly string[]).includes(raw)) return raw as MatterTab;
  return ALIASES[raw] ?? "deadlines";
}

/** Deadlines a rule calculated that no lawyer has checked yet (the ones with a Confirm button). */
export function deadlinesToCheck(deadlines: Deadline[]): number {
  return deadlines.filter((deadline) => deadline.status === "unconfirmed" || deadline.status === "needs_review").length;
}

export function openTasks(tasks: Task[]): number {
  return tasks.filter((task) => !task.done).length;
}
