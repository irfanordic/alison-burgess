import { Badge } from "@/components/ui/badge";
import type { ConflictDecision } from "@/lib/types";

const styles: Record<ConflictDecision | "pending", { label: string; className: string }> = {
  pending: { label: "Awaiting decision", className: "bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200" },
  clear: { label: "Clear", className: "bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200" },
  conflict: { label: "Conflict — declined", className: "bg-red-100 text-red-900 dark:bg-red-950 dark:text-red-200" },
  waived: { label: "Waived with consent", className: "bg-sky-100 text-sky-900 dark:bg-sky-950 dark:text-sky-200" },
};

export function DecisionBadge({ decision }: { decision: ConflictDecision | null }) {
  const style = styles[decision ?? "pending"];
  return <Badge className={style.className}>{style.label}</Badge>;
}
