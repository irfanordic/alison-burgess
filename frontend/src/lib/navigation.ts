import {
  BadgeDollarSign,
  BellRing,
  CalendarDays,
  Clock,
  Download,
  Columns3,
  FolderKanban,
  Workflow,
  LayoutDashboard,
  Mail,
  Receipt,
  ScanSearch,
  ScrollText,
  ShieldCheck,
  Users,
  UsersRound,
  type LucideIcon,
} from "lucide-react";
import type { Ability } from "./types";

export type NavItem = {
  href: string;
  label: string;
  icon: LucideIcon;
  /** Hidden unless the user's role has this ability. The backend still enforces it. */
  ability?: Ability;
  /** Shown greyed out with a "Soon" tag — planned in the PRD milestones. */
  soon?: boolean;
};

export type NavSection = { title?: string; items: NavItem[] };

/** One source of truth for the sidebar and the mobile menu. */
export const NAVIGATION: NavSection[] = [
  {
    items: [
      { href: "/dashboard", label: "Dashboard", icon: LayoutDashboard },
      { href: "/matters", label: "Matters", icon: FolderKanban },
      { href: "/pipeline", label: "Pipeline", icon: Columns3 },
      { href: "/contacts", label: "Contacts", icon: UsersRound },
      { href: "/conflicts", label: "Conflict checks", icon: ScanSearch },
      { href: "/calendar", label: "Calendar", icon: CalendarDays },
      { href: "/time", label: "Time", icon: Clock },
      { href: "/billing", label: "Billing", icon: Receipt, ability: "view-billing" },
    ],
  },
  {
    title: "Settings",
    items: [
      { href: "/settings/members", label: "Team", icon: Users },
      { href: "/settings/pipelines", label: "Pipelines", icon: Workflow, ability: "manage-pipelines" },
      { href: "/settings/reminders", label: "Reminders", icon: BellRing },
      { href: "/settings/email", label: "Email", icon: Mail },
      { href: "/settings/rates", label: "Rates & invoices", icon: BadgeDollarSign, ability: "view-billing" },
      { href: "/settings/security", label: "Security", icon: ShieldCheck },
      { href: "/settings/audit-log", label: "Audit log", icon: ScrollText, ability: "view-audit-log" },
      { href: "/settings/export", label: "Export data", icon: Download, ability: "export-firm-data" },
    ],
  },
];
