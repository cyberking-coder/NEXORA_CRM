"use client";

import { formatDateTime, formatRelative, MISSING } from "@/lib/format";
import { useNow } from "@/lib/hooks";
import { cn } from "@/lib/utils";
import { Tooltip } from "./tooltip";

/** Relative time with a tooltip showing the absolute IST date-time (spec 5). */
export function RelativeTime({ value, className, prefix }: { value: string | null | undefined; className?: string; prefix?: string }) {
  const now = useNow();
  if (!value) return <span className={cn("text-text-secondary", className)}>{MISSING}</span>;
  const absolute = formatDateTime(value);
  return (
    <Tooltip content={absolute}>
      <time dateTime={value} className={cn("whitespace-nowrap rounded-sm", className)}>
        {prefix}
        <span aria-hidden={now ? true : undefined}>{now ? formatRelative(value, now) : absolute}</span>
        {now && <span className="sr-only">{formatRelative(value, now)} ({absolute})</span>}
      </time>
    </Tooltip>
  );
}
