import type { AgingBucket, InvoiceLine, InvoiceStatus, PaymentMethod } from "./types";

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

// Mirrors App\Enums\PaymentMethod.
export const PAYMENT_METHODS: { value: PaymentMethod; label: string }[] = [
  { value: "check", label: "Check" },
  { value: "card", label: "Card" },
  { value: "bank_transfer", label: "Bank transfer" },
  { value: "cash", label: "Cash" },
  { value: "other", label: "Other" },
];

/** Colour for "how late": the older the debt, the louder. */
export const BUCKET_TONE: Record<AgingBucket, string> = {
  current: "text-muted-foreground",
  "1_30": "text-amber-700 dark:text-amber-400",
  "31_60": "text-orange-700 dark:text-orange-400",
  "61_90": "text-destructive",
  "90_plus": "text-destructive font-semibold",
};

/** "Due in 3 days" / "due today" / "12 days overdue" for an unpaid invoice. */
export function overdueText(daysOverdue: number): string {
  if (daysOverdue <= 0) return "not overdue";
  return `${daysOverdue} day${daysOverdue === 1 ? "" : "s"} overdue`;
}
