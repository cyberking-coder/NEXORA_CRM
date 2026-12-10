"use client";

import { Menu, Search } from "lucide-react";
import { usePathname } from "next/navigation";
import { useEffect, useState } from "react";
import { Button, IconButton } from "@/components/ui/button";
import { cn } from "@/lib/utils";
import { CreateMenu } from "./create-menu";
import { sectionTitle } from "./nav-config";
import { NotificationsMenu } from "./notifications-menu";
import { UserAvatarButton } from "./user-menu";

/** Topbar (spec 6.2): 64px, white, bottom border. Mobile: menu + page title + search. */
export function Topbar({ onOpenSearch, onOpenNav, showMenuButton }: { onOpenSearch: () => void; onOpenNav: () => void; showMenuButton: boolean }) {
  const pathname = usePathname();
  const [shortcut, setShortcut] = useState("Ctrl K");
  useEffect(() => {
    if (/Mac|iPhone|iPad/.test(navigator.userAgent)) setShortcut("⌘K");
  }, []);
  return (
    <header className="sticky top-0 z-topbar flex h-16 shrink-0 items-center gap-2 border-b border-border bg-surface px-2 sm:gap-4 sm:px-6">
      {showMenuButton && <IconButton label="Open navigation" icon={<Menu strokeWidth={1.5} aria-hidden="true" />} onClick={onOpenNav} tooltip={false} />}
      {/* Mobile: section title */}
      <p className="min-w-0 flex-1 truncate text-h2 text-text-primary sm:hidden" aria-hidden="true">
        {sectionTitle(pathname)}
      </p>
      <IconButton label="Search" icon={<Search strokeWidth={1.5} aria-hidden="true" />} onClick={onOpenSearch} className="sm:hidden" tooltip={false} />
      {/* Tablet and up: global search trigger */}
      <button
        type="button"
        onClick={onOpenSearch}
        aria-keyshortcuts="Meta+K Control+K"
        className={cn(
          "hidden h-10 w-full max-w-search items-center gap-2 rounded-md border border-border bg-subtle px-3 text-left text-body text-text-placeholder sm:flex",
          "transition-colors duration-fast ease-out hover:border-border-strong",
        )}
      >
        <Search className="size-4 shrink-0 text-text-secondary" strokeWidth={1.5} aria-hidden="true" />
        <span className="flex-1 truncate">Search contacts, deals, invoices…</span>
        <kbd className="rounded-sm border border-border bg-surface px-1.5 font-sans text-caption text-text-secondary">{shortcut}</kbd>
      </button>
      <div className="ml-auto hidden items-center gap-2 sm:flex">
        <CreateMenu />
      </div>
      <NotificationsMenu />
      <div className="hidden sm:block">
        <UserAvatarButton />
      </div>
    </header>
  );
}

/** Mobile floating primary action, 56px, bottom-right above the tab bar (spec 10). */
export function MobileFab({ label, icon, onClick }: { label: string; icon: React.ReactNode; onClick: () => void }) {
  return (
    <Button variant="primary" aria-label={label} onClick={onClick} className="fixed bottom-fab right-4 z-20 size-14 rounded-full p-0 shadow-drag sm:hidden">
      {icon}
    </Button>
  );
}
