import Link from "next/link";
import { cn } from "@/lib/utils";

/** The two Billing views. A server component: just links, no state. */
export function BillingTabs({ current }: { current: "invoices" | "receivables" }) {
  const tabs = [
    { key: "invoices", href: "/billing", label: "Invoices" },
    { key: "receivables", href: "/billing/receivables", label: "Who owes what" },
  ] as const;

  return (
    <nav aria-label="Billing views" className="flex gap-4 border-b text-sm">
      {tabs.map((tab) => (
        <Link
          key={tab.key}
          href={tab.href}
          aria-current={tab.key === current ? "page" : undefined}
          className={cn("-mb-px border-b-2 border-transparent pb-2 text-muted-foreground hover:text-foreground", tab.key === current && "border-foreground font-medium text-foreground")}
        >
          {tab.label}
        </Link>
      ))}
    </nav>
  );
}
