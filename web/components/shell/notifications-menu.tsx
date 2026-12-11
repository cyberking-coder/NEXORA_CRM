"use client";

import { Bell, CheckCheck, IndianRupee, KanbanSquare, AtSign, Receipt, SquareCheck } from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { listNotifications, markNotificationsRead } from "@/lib/api";
import { useQuery } from "@/lib/hooks";
import type { AppNotification } from "@/lib/types";
import { cn } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import { RelativeTime } from "@/components/ui/relative-time";
import { Skeleton } from "@/components/ui/skeleton";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { toast } from "@/components/ui/toast";

const ICON = { payment: IndianRupee, deal: KanbanSquare, task: SquareCheck, mention: AtSign, invoice: Receipt } as const;

function Item({ n, onOpen }: { n: AppNotification; onOpen: () => void }) {
  const Icon = ICON[n.kind];
  return (
    <li>
      <Link href={n.href} onClick={onOpen} className="flex gap-3 rounded-md px-3 py-3 hover:bg-subtle">
        <span className="inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-neutral-bg text-neutral-fg" aria-hidden="true">
          <Icon className="size-4" strokeWidth={1.5} />
        </span>
        <span className="min-w-0 flex-1">
          <span className={cn("block text-body-sm", n.read ? "text-text-secondary" : "font-medium text-text-primary")}>{n.text}</span>
          <span className="mt-0.5 block text-caption font-medium text-text-secondary">
            <RelativeTime value={n.at} />
          </span>
        </span>
        {!n.read && (
          <span className="mt-1.5 size-2 shrink-0 rounded-full bg-primary-600">
            <span className="sr-only">Unread</span>
          </span>
        )}
      </Link>
    </li>
  );
}

/** Bell dropdown 380px: tabs All / Unread, unread dot, "Mark all as read" (spec 7). */
export function NotificationsMenu() {
  const [open, setOpen] = useState(false);
  const q = useQuery("notifications", listNotifications);
  const items = q.data ?? [];
  const unread = items.filter((n) => !n.read);
  const markAll = async () => {
    try {
      await markNotificationsRead();
    } catch (e) {
      console.error(e);
      toast.error("Couldn’t mark notifications as read", { onRetry: markAll });
    }
  };
  const list = (rows: AppNotification[], emptyText: string) =>
    q.status === "loading" ? (
      <div className="flex flex-col gap-3 p-3">
        {[0, 1, 2].map((i) => (
          <div key={i} className="flex gap-3">
            <Skeleton className="size-8 rounded-full" />
            <div className="flex flex-1 flex-col gap-2">
              <Skeleton className="h-3 w-4/5" />
              <Skeleton className="h-3 w-1/3" />
            </div>
          </div>
        ))}
      </div>
    ) : q.status === "error" ? (
      <div className="p-6 text-center text-body-sm text-text-secondary">
        Couldn’t load notifications.{" "}
        <Button variant="link" size="sm" onClick={q.retry}>
          Retry
        </Button>
      </div>
    ) : rows.length === 0 ? (
      <p className="p-6 text-center text-body-sm text-text-secondary">{emptyText}</p>
    ) : (
      <ul className="flex flex-col p-1">
        {rows.map((n) => (
          <Item key={n.id} n={n} onOpen={() => setOpen(false)} />
        ))}
      </ul>
    );

  return (
    <Popover open={open} onOpenChange={setOpen}>
      <PopoverTrigger asChild>
        <Button variant="ghost" size="icon" aria-label={unread.length ? `Notifications, ${unread.length} unread` : "Notifications"} className="relative">
          <Bell strokeWidth={1.5} aria-hidden="true" />
          {unread.length > 0 && <span className="absolute right-2 top-2 size-2 rounded-full bg-danger-fg ring-2 ring-surface" aria-hidden="true" />}
        </Button>
      </PopoverTrigger>
      <PopoverContent align="end" className="w-notif-menu max-w-[calc(100vw-16px)] p-0">
        <Tabs defaultValue="all">
          <div className="flex items-center justify-between gap-2 px-4 pt-3">
            <h2 className="text-h2">Notifications</h2>
            <Button variant="ghost" size="sm" disabled={!unread.length} onClick={markAll} icon={<CheckCheck strokeWidth={1.5} aria-hidden="true" />}>
              Mark all as read
            </Button>
          </div>
          <TabsList aria-label="Filter notifications" className="px-4">
            <TabsTrigger value="all">All</TabsTrigger>
            <TabsTrigger value="unread" count={unread.length}>
              Unread
            </TabsTrigger>
          </TabsList>
          <div className="max-h-96 overflow-y-auto scrollbar-thin">
            <TabsContent value="all">{list(items, "No notifications yet.")}</TabsContent>
            <TabsContent value="unread">{list(unread, "You’re all caught up.")}</TabsContent>
          </div>
        </Tabs>
      </PopoverContent>
    </Popover>
  );
}
