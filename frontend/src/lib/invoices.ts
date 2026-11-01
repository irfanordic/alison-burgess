import type { InvoiceLine, InvoiceStatus } from "./types";

/** Badge colour per status (Tailwind classes). */
export const STATUS_TONE: Record<InvoiceStatus, string> = {
  draft: "bg-muted text-muted-foreground",
  sent: "bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300",
  partially_paid: "bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300",
  paid: "bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-300",
  void: "bg-red-100 text-red-800 line-through dark:bg-red-950 dark:text-red-300",
};

export const SECTIONS: { key: InvoiceLine["section"]; title: string }[] = [
  { key: "fees", title: "Legal fees" },
  { key: "expenses", title: "Expenses" },
  { key: "pass_through", title: "Pass-through costs (paid on the client’s behalf, at cost)" },
];

/** The lines of one section, in invoice order. Empty sections are skipped by the caller. */
export function linesBySection(lines: InvoiceLine[]) {
  return SECTIONS.map((section) => ({ ...section, lines: lines.filter((line) => line.section === section.key) })).filter((s) => s.lines.length > 0);
}
