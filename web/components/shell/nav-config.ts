import {
  Building2,
  ChartColumn,
  CircleHelp,
  CreditCard,
  Inbox,
  KanbanSquare,
  LayoutDashboard,
  Receipt,
  Settings,
  SquareCheck,
  Users,
  Wallet,
  type LucideIcon,
} from "lucide-react";

export interface NavItem {
  label: string;
  href: string;
  icon: LucideIcon;
  /** Extra path prefixes that mark this item active. */
  match?: (pathname: string) => boolean;
  badgeKey?: "tasks";
}
export interface NavGroup {
  label: string;
  items: NavItem[];
}

/** Sidebar groups (spec 6.1). */
export const NAV_GROUPS: NavGroup[] = [
  {
    label: "Main",
    items: [
      { label: "Dashboard", href: "/", icon: LayoutDashboard, match: (p) => p === "/" },
      { label: "Inbox", href: "/inbox", icon: Inbox },
      { label: "Tasks", href: "/tasks", icon: SquareCheck, badgeKey: "tasks" },
    ],
  },
  {
    label: "Sales",
    items: [
      { label: "Contacts", href: "/contacts", icon: Users },
      { label: "Companies", href: "/companies", icon: Building2 },
      { label: "Sales pipeline", href: "/pipeline", icon: KanbanSquare },
    ],
  },
  {
    label: "Finance",
    items: [
      { label: "Invoices", href: "/finance", icon: Receipt, match: (p) => p === "/finance" },
      { label: "Payments", href: "/finance/payments", icon: CreditCard },
      { label: "Expenses", href: "/finance/expenses", icon: Wallet },
    ],
  },
  { label: "Insights", items: [{ label: "Reports", href: "/reports", icon: ChartColumn }] },
];

export const NAV_BOTTOM: NavItem[] = [
  { label: "Settings", href: "/settings", icon: Settings },
  { label: "Help", href: "/help", icon: CircleHelp },
];

export function isActive(item: NavItem, pathname: string) {
  if (item.match) return item.match(pathname);
  return pathname === item.href || pathname.startsWith(`${item.href}/`);
}

/** Section title shown in the mobile top bar. */
export function sectionTitle(pathname: string): string {
  if (pathname === "/") return "Dashboard";
  if (pathname.startsWith("/dev")) return "Components";
  for (const g of NAV_GROUPS) for (const i of g.items) if (i.href !== "/" && isActive(i, pathname)) return i.label === "Invoices" ? "Finance" : i.label;
  for (const i of NAV_BOTTOM) if (isActive(i, pathname)) return i.label;
  return "NEXORA";
}
