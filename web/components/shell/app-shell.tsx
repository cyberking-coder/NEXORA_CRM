"use client";

import * as DialogPrimitive from "@radix-ui/react-dialog";
import dynamic from "next/dynamic";
import { usePathname } from "next/navigation";
import { useEffect, useMemo, useState, type ReactNode } from "react";
import { currentUser, DATA_MODE, listTasks } from "@/lib/api";
import { istDayDiff } from "@/lib/format";
import { useLocalStorage, useQuery, useViewport } from "@/lib/hooks";
import { cn } from "@/lib/utils";
import { CreateProvider } from "@/components/forms/create-provider";
import { DemoBanner } from "./demo-banner";
import { SessionGate } from "./session-gate";
import { MobileTabBar } from "./mobile-tab-bar";
import { Sidebar } from "./sidebar";
import { Topbar } from "./topbar";

// Loaded on first open (⌘K / Ctrl K or the search field): not needed to render a page.
const CommandPalette = dynamic(() => import("./command-palette").then((m) => m.CommandPalette), { ssr: false });

function NavDrawer({ open, onOpenChange, badges }: { open: boolean; onOpenChange: (o: boolean) => void; badges: { tasks?: number } }) {
  return (
    <DialogPrimitive.Root open={open} onOpenChange={onOpenChange}>
      <DialogPrimitive.Portal>
        <DialogPrimitive.Overlay data-animate className="fixed inset-0 z-drawer bg-overlay animate-[fade-in_var(--motion-slow)_ease-out]" />
        <DialogPrimitive.Content data-animate aria-describedby={undefined} className="fixed inset-y-0 left-0 z-drawer flex animate-[slide-in-left_var(--motion-slow)_ease-out] shadow-modal focus:outline-none">
          <DialogPrimitive.Title className="sr-only">Navigation</DialogPrimitive.Title>
          <Sidebar collapsed={false} canCollapse={false} badges={badges} onNavigate={() => onOpenChange(false)} />
        </DialogPrimitive.Content>
      </DialogPrimitive.Portal>
    </DialogPrimitive.Root>
  );
}

/**
 * App shell (spec 6): skip link, sidebar (240/72, collapsible on laptop+, overlay on tablet,
 * drawer on mobile), topbar, main landmark, mobile bottom tab bar, command palette (⌘K).
 */
export function AppShell({ children }: { children: ReactNode }) {
  // Live mode: the signed-in session must load before any screen renders.
  if (DATA_MODE === "live") {
    return (
      <SessionGate>
        <Shell>{children}</Shell>
      </SessionGate>
    );
  }
  return <Shell>{children}</Shell>;
}

function Shell({ children }: { children: ReactNode }) {
  const viewport = useViewport();
  const pathname = usePathname();
  const [collapsedPref, setCollapsedPref] = useLocalStorage("nexora.sidebar.collapsed", false);
  const [navOpen, setNavOpen] = useState(false);
  const [searchOpen, setSearchOpen] = useState(false);
  const [paletteUsed, setPaletteUsed] = useState(false);
  useEffect(() => {
    if (searchOpen) setPaletteUsed(true);
  }, [searchOpen]);

  const isTablet = viewport === "tablet";
  const isMobile = viewport === "mobile";
  const collapsed = isTablet ? true : collapsedPref;

  const tasks = useQuery("shell-tasks", listTasks);
  const badges = useMemo(() => {
    const me = currentUser().id;
    const now = new Date();
    const due = (tasks.data ?? []).filter((t) => !t.done && t.assigneeId === me && istDayDiff(now, t.dueAt) <= 0).length;
    return { tasks: due || undefined };
  }, [tasks.data]);

  useEffect(() => setNavOpen(false), [pathname]);

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === "k") {
        e.preventDefault();
        setSearchOpen((o) => !o);
      }
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, []);

  return (
    <CreateProvider>
      <a
        href="#main"
        className="sr-only z-tooltip rounded-md bg-primary-600 px-4 py-2 text-body font-medium text-white focus:not-sr-only focus:fixed focus:left-4 focus:top-4"
      >
        Skip to main content
      </a>
      <div className="min-h-dvh">
        <aside className={cn("fixed inset-y-0 left-0 z-sidebar hidden sm:block")} aria-label="Sidebar">
          <Sidebar collapsed={collapsed} canCollapse={!isTablet && !isMobile} onToggle={() => setCollapsedPref(!collapsedPref)} badges={badges} />
        </aside>
        <div className={cn("flex min-h-dvh min-w-0 flex-col sm:pl-[var(--sidebar-w-collapsed)]", !collapsed && "lg:pl-[var(--sidebar-w)]")}>
          <DemoBanner />
          <Topbar onOpenSearch={() => setSearchOpen(true)} onOpenNav={() => setNavOpen(true)} showMenuButton={isMobile || isTablet} />
          <main id="main" tabIndex={-1} className="min-w-0 flex-1 px-4 pb-tabbar pt-4 focus:outline-none sm:px-6 sm:pb-6 sm:pt-6 lg:px-8 lg:pb-8 lg:pt-8">
            {children}
          </main>
        </div>
        <MobileTabBar onMore={() => setNavOpen(true)} />
        <NavDrawer open={navOpen} onOpenChange={setNavOpen} badges={badges} />
        {paletteUsed && <CommandPalette open={searchOpen} onOpenChange={setSearchOpen} />}
      </div>
    </CreateProvider>
  );
}
