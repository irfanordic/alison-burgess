import { formatMoney } from "./time";

type Values = Record<string, unknown> | null;

/** What the audit log page needs from an entry to describe it. */
export type AuditChange = { before: Values; after: Values; metadata: Values };

// Ids mean nothing to a reader; the "What" column and the link already say which record it was.
const HIDDEN = /(^id$|_id$|^password|token|secret)/;

/** "closing_reason" → "Closing reason", "total_cents" → "Total". */
export function auditLabel(key: string): string {
  const words = key.replace(/_cents$/, "").replaceAll("_", " ");
  return words.charAt(0).toUpperCase() + words.slice(1);
}

/** A stored value as a person would write it. */
export function auditValue(key: string, value: unknown): string {
  if (value === null || value === undefined || value === "") return "—";
  if (typeof value === "boolean") return value ? "Yes" : "No";
  if (key.endsWith("_cents") && typeof value === "number") return formatMoney(value);
  if (typeof value === "object") return JSON.stringify(value);
  return String(value);
}

/**
 * An entry's before/after/metadata → readable lines, at most `limit` of them:
 * "Closing reason: Plan signed", "Stage: Intake → Appointment", "Total: $2,500.00".
 * Unchanged fields of an edit are left out.
 */
export function describeChanges({ before, after, metadata }: AuditChange, limit = 6): string[] {
  const lines: string[] = [];
  const keys = [...new Set([...Object.keys(after ?? {}), ...Object.keys(before ?? {})])].filter((key) => !HIDDEN.test(key));

  for (const key of keys) {
    const was = before?.[key];
    const now = after?.[key];
    if (before && after && JSON.stringify(was) === JSON.stringify(now)) continue;
    if (before && after) lines.push(`${auditLabel(key)}: ${auditValue(key, was)} → ${auditValue(key, now)}`);
    else lines.push(`${auditLabel(key)}: ${auditValue(key, after ? now : was)}`);
  }
  for (const [key, value] of Object.entries(metadata ?? {})) {
    if (!HIDDEN.test(key)) lines.push(`${auditLabel(key)}: ${auditValue(key, value)}`);
  }

  return lines.length > limit ? [...lines.slice(0, limit), `+${lines.length - limit} more`] : lines;
}

/** Where the record lives in the app, if it has a page: matters, contacts, invoices, conflict checks. */
export function auditLink(subjectType: string | null, subjectId: number | null): string | null {
  if (!subjectType || !subjectId) return null;
  const pages: Record<string, string> = { Matter: "matters", Contact: "contacts", Invoice: "invoices", ConflictCheck: "conflicts" };
  const page = pages[subjectType.split("\\").pop() ?? ""];
  return page ? `/${page}/${subjectId}` : null;
}
