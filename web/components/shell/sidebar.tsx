"use client";

import { ChevronsLeft, ChevronsRight } from "lucide-react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { currentUser } from "@/lib/api";
import { Avatar } from "@/components/ui/avatar";
import { Tooltip } from "@/components/ui/tooltip";
import { cn } from "@/lib/utils";
import { Logo } from "./logo";
import { isActive, NAV_BOTTOM, NAV_GROUPS, type NavItem } from "./nav-config";
import { UserMenu } from "./user-menu";

function NavLink({ item, collapsed, badge, onNavigate }: { item: NavItem; collapsed: boolean; badge?: number; onNavigate?: () => void }) {
  const pathname = usePathname();
  const active = isActive(item, pathname);
  const Icon = item.icon;
  const link = (
    <Link
      href={item.href}
      onClick={onNavigate}
      aria-current={active ? "page" : undefined}
      aria-label={collapsed ? (badge ? `${item.label}, ${badge} due` : item.label) : undefined}
      className={cn(
        "relative flex h-10 items-center gap-3 rounded-md px-3 text-body font-medium transition-colors duration-fast ease-out coarse:h-11",
        active ? "bg-nav-active text-nav-text-active" : "text-nav-text hover:bg-nav-hover hover:text-nav-text-active",
        collapsed && "justify-center px-0",
      )}
    >
      <Icon className="size-5 shrink-0" strokeWidth={1.5} aria-hidden="true" />
      {!collapsed && <span className="flex-1 truncate">{item.label}</span>}
      {!!badge && !collapsed && (
        <span className="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-primary-600 px-1.5 text-caption font-medium text-white tabular">
          <span className="sr-only">, </span>
          {badge}
          <span className="sr-only"> due</span>
        </span>
      )}
      {!!badge && collapsed && <span className="absolute right-3 top-2 size-2 rounded-full bg-primary-400" aria-hidden="true" />}
    </Link>
  );
  return (
    <li>
      <Tooltip content={item.label} side="right" disabled={!collapsed}>
        {link}
      </Tooltip>
    </li>
  );
}

/**
 * Sidebar (spec 6.1): deep navy, grouped with sentence-case section labels, 240 expanded /
 * 72 collapsed (icons + tooltips). Collapse state is owned by AppShell (localStorage).
 */
export function Sidebar({
  collapsed,
  onToggle,
  canCollapse,
  badges,
  onNavigate,
  className,
}: {
  collapsed: boolean;
  onToggle?: () => void;
  canCollapse: boolean;
  badges: { tasks?: number };
  onNavigate?: () => void;
  className?: string;
}) {
  const me = currentUser();
  return (
    <div className={cn("flex h-full flex-col bg-nav-bg", collapsed ? "w-sidebar-collapsed" : "w-sidebar", className)}>
      <div className={cn("flex h-16 shrink-0 items-center", collapsed ? "justify-center" : "px-6")}>
        <Link href="/" onClick={onNavigate} className="rounded-md">
          <Logo collapsed={collapsed} />
        </Link>
      </div>
      <nav aria-label="Main" className="flex min-h-0 flex-1 flex-col overflow-y-auto px-3 pb-3 scrollbar-thin">
        {NAV_GROUPS.map((group) => (
          <div key={group.label} className="mt-4 first:mt-2">
            {collapsed ? (
              <div className="mx-3 mb-2 h-px bg-nav-hover" role="presentation" />
            ) : (
              <h2 className="mb-1 px-3 text-caption font-medium text-nav-label">{group.label}</h2>
            )}
            <ul className="flex flex-col gap-1" aria-label={collapsed ? group.label : undefined}>
              {group.items.map((item) => (
                <NavLink key={item.href} item={item} collapsed={collapsed} badge={item.badgeKey ? badges[item.badgeKey] : undefined} onNavigate={onNavigate} />
              ))}
            </ul>
          </div>
        ))}
      </nav>
      <div className="shrink-0 border-t border-nav-hover px-3 py-3">
        <ul className="flex flex-col gap-1">
          {NAV_BOTTOM.map((item) => (
            <NavLink key={item.href} item={item} collapsed={collapsed} onNavigate={onNavigate} />
          ))}
        </ul>
        <div className="mt-2">
          <UserMenu
            side={collapsed ? "right" : "top"}
            align="start"
            trigger={
              <button
                type="button"
                className={cn("flex h-12 w-full items-center gap-3 rounded-md px-2 text-left hover:bg-nav-hover", collapsed && "justify-center px-0")}
              >
                <Avatar name={me.name} size={32} decorative />
                {collapsed && <span className="sr-only">{me.name}, account menu</span>}
                {!collapsed && (
                  <span className="min-w-0 flex-1">
                    <span className="block truncate text-body-sm font-medium text-nav-text-active">{me.name}</span>
                    <span className="block truncate text-caption font-normal text-nav-label">
                      {me.role}
                      <span className="sr-only">, account menu</span>
                    </span>
                  </span>
                )}
              </button>
            }
          />
        </div>
        {canCollapse && onToggle && (
          <Tooltip content={collapsed ? "Expand sidebar" : "Collapse sidebar"} side="right">
            <button
              type="button"
              onClick={onToggle}
              aria-label={collapsed ? "Expand sidebar" : "Collapse sidebar"}
              aria-expanded={!collapsed}
              className={cn("mt-1 flex h-10 w-full items-center gap-3 rounded-md px-3 text-body-sm text-nav-text hover:bg-nav-hover hover:text-nav-text-active", collapsed && "justify-center px-0")}
            >
              {collapsed ? <ChevronsRight className="size-5" strokeWidth={1.5} aria-hidden="true" /> : <ChevronsLeft className="size-5" strokeWidth={1.5} aria-hidden="true" />}
              {!collapsed && <span>Collapse</span>}
            </button>
          </Tooltip>
        )}
      </div>
    </div>
  );
}
