"use client";

import { Ellipsis, Home, KanbanSquare, Users, Wallet } from "lucide-react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { cn } from "@/lib/utils";

const TABS = [
  { label: "Home", href: "/", icon: Home, active: (p: string) => p === "/" },
  { label: "Contacts", href: "/contacts", icon: Users, active: (p: string) => p.startsWith("/contacts") },
  { label: "Pipeline", href: "/pipeline", icon: KanbanSquare, active: (p: string) => p.startsWith("/pipeline") },
  { label: "Finance", href: "/finance", icon: Wallet, active: (p: string) => p.startsWith("/finance") },
];

/** Bottom tab bar on mobile: Home, Contacts, Pipeline, Finance, More (spec 10). */
export function MobileTabBar({ onMore }: { onMore: () => void }) {
  const pathname = usePathname();
  const item = "flex h-16 min-w-0 flex-1 flex-col items-center justify-center gap-1 text-caption font-medium";
  return (
    <nav aria-label="Primary" className="fixed inset-x-0 bottom-0 z-topbar border-t border-border bg-surface pb-[env(safe-area-inset-bottom)] sm:hidden">
      <ul className="flex">
        {TABS.map((t) => {
          const active = t.active(pathname);
          return (
            <li key={t.href} className="flex flex-1">
              <Link href={t.href} aria-current={active ? "page" : undefined} className={cn(item, active ? "text-primary-600" : "text-text-secondary")}>
                <t.icon className="size-5" strokeWidth={1.5} aria-hidden="true" />
                {t.label}
              </Link>
            </li>
          );
        })}
        <li className="flex flex-1">
          <button type="button" onClick={onMore} className={cn(item, "text-text-secondary")} aria-haspopup="dialog">
            <Ellipsis className="size-5" strokeWidth={1.5} aria-hidden="true" />
            More
          </button>
        </li>
      </ul>
    </nav>
  );
}
