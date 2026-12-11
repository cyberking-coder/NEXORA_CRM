"use client";

import { ArrowRightLeft, CalendarClock, IndianRupee, Mail, MessageCircle, MessageSquareText, Phone, StickyNote, type LucideIcon } from "lucide-react";
import { useMemo, useState } from "react";
import type { ActivityItem } from "@/lib/api";
import { formatDayGroup } from "@/lib/format";
import { useNow } from "@/lib/hooks";
import type { ActivityType } from "@/lib/types";
import { cn } from "@/lib/utils";
import { Button } from "./button";
import { RelativeTime } from "./relative-time";
import { Skeleton } from "./skeleton";

export const ACTIVITY_META: Record<ActivityType, { icon: LucideIcon; label: string; tint: string }> = {
  call: { icon: Phone, label: "Call", tint: "bg-info-bg text-info-fg" },
  email: { icon: Mail, label: "Email", tint: "bg-primary-100 text-primary-800" },
  whatsapp: { icon: MessageCircle, label: "WhatsApp", tint: "bg-success-bg text-success-fg" },
  sms: { icon: MessageSquareText, label: "SMS", tint: "bg-neutral-bg text-neutral-fg" },
  note: { icon: StickyNote, label: "Note", tint: "bg-warning-bg text-warning-fg" },
  meeting: { icon: CalendarClock, label: "Meeting", tint: "bg-primary-100 text-primary-800" },
  payment: { icon: IndianRupee, label: "Payment", tint: "bg-success-bg text-success-fg" },
  stage: { icon: ArrowRightLeft, label: "Stage change", tint: "bg-neutral-bg text-neutral-fg" },
};

export function ActivityIcon({ type, size = 32 }: { type: ActivityType; size?: 24 | 32 }) {
  const meta = ACTIVITY_META[type];
  const Icon = meta.icon;
  return (
    <span className={cn("inline-flex shrink-0 items-center justify-center rounded-full", size === 32 ? "size-8" : "size-6", meta.tint)} aria-hidden="true">
      <Icon className={size === 32 ? "size-4" : "size-3"} strokeWidth={1.5} />
    </span>
  );
}

/**
 * Activity timeline (spec 7): grouped by day ("Today", "Yesterday", "8 Dec 2026"); item =
 * 32px type icon + title 14/600 + body 13/20 + meta (actor · relative time). "Load more" at 20.
 */
export function ActivityTimeline({ items, pageSize = 20, showContact, className }: { items: ActivityItem[]; pageSize?: number; showContact?: boolean; className?: string }) {
  const [limit, setLimit] = useState(pageSize);
  const now = useNow();
  const groups = useMemo(() => {
    const out: { label: string; items: ActivityItem[] }[] = [];
    for (const item of items.slice(0, limit)) {
      const label = now ? formatDayGroup(item.at, now) : "";
      const last = out[out.length - 1];
      if (last && last.label === label) last.items.push(item);
      else out.push({ label, items: [item] });
    }
    return out;
  }, [items, limit, now]);

  return (
    <div className={className}>
      {groups.map((g) => (
        <section key={g.label} aria-label={g.label} className="mb-4 last:mb-0">
          <h3 className="mb-2 text-caption font-medium text-text-secondary">{g.label}</h3>
          <ol className="relative flex flex-col">
            {g.items.map((a, i) => (
              <li key={a.id} className="relative flex gap-3 pb-4 last:pb-0">
                {i < g.items.length - 1 && <span className="absolute bottom-0 left-4 top-8 w-px bg-divider" aria-hidden="true" />}
                <ActivityIcon type={a.type} />
                <div className="min-w-0 flex-1 pt-1">
                  <p className="text-h3 text-text-primary">
                    <span className="sr-only">{ACTIVITY_META[a.type].label}: </span>
                    {a.title}
                    {showContact && <span className="font-normal text-text-secondary"> · {a.contactName}</span>}
                  </p>
                  {a.body && <p className="prose-width mt-0.5 whitespace-pre-line break-words text-body-sm leading-5 text-text-primary">{a.body}</p>}
                  <p className="mt-1 text-caption font-medium text-text-secondary">
                    {a.actorName} · <RelativeTime value={a.at} />
                  </p>
                </div>
              </li>
            ))}
          </ol>
        </section>
      ))}
      {items.length > limit && (
        <Button variant="secondary" size="sm" className="mt-2 w-full" onClick={() => setLimit((l) => l + pageSize)}>
          Load more
        </Button>
      )}
    </div>
  );
}

export function TimelineSkeleton({ rows = 5 }: { rows?: number }) {
  return (
    <div className="flex flex-col gap-4">
      {Array.from({ length: rows }, (_, i) => (
        <div key={i} className="flex gap-3">
          <Skeleton className="size-8 shrink-0 rounded-full" />
          <div className="flex flex-1 flex-col gap-2 pt-1">
            <Skeleton className="h-3 w-2/5" />
            <Skeleton className="h-3 w-4/5" />
          </div>
        </div>
      ))}
    </div>
  );
}
