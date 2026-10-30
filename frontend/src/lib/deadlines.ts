import type { DeadlineStatus } from "./types";

// Shared by the matter page (client) and the dashboard (server), so it can't live in a "use client" file.
export const deadlineStatusBadge: Record<DeadlineStatus, { label: string; variant: "default" | "secondary" | "destructive" | "outline" }> = {
  needs_date: { label: "Needs a date", variant: "outline" },
  unconfirmed: { label: "Unconfirmed", variant: "secondary" },
  confirmed: { label: "Confirmed", variant: "default" },
  needs_review: { label: "Needs review", variant: "destructive" },
};
