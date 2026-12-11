import Link from "next/link";
import type { ReactNode } from "react";
import type { Delta } from "@/lib/format";
import { cn } from "@/lib/utils";
import { Skeleton } from "./skeleton";
import { Sparkline } from "./sparkline";

/**
 * KPI card (spec 7): label (13 secondary) → value (28/600 tabular) → delta line (12/500,
 * ▲/▼ + text) → optional 32px sparkline. The whole card links to its detail report.
 */
export function KpiCard({
  label,
  value,
  delta,
  deltaContext,
  positiveIsGood = true,
  subline,
  sublineTone,
  spark,
  href,
  className,
}: {
  label: string;
  value: string;
  delta?: Delta | null;
  deltaContext?: string;
  positiveIsGood?: boolean;
  subline?: ReactNode;
  sublineTone?: "warning" | "danger" | "secondary";
  spark?: number[];
  href: string;
  className?: string;
}) {
  const good = delta && delta.direction !== "flat" ? (delta.direction === "up") === positiveIsGood : null;
  return (
    <Link
      href={href}
      className={cn(
        "group flex min-w-kpi flex-col rounded-lg border border-border bg-surface p-4 transition-colors duration-fast ease-out hover:border-border-strong sm:p-5",
        className,
      )}
    >
      <span className="text-body-sm text-text-secondary">{label}</span>
      <span className="mt-1 text-kpi text-text-primary tabular">{value}</span>
      <div className="mt-1 flex min-h-4 flex-wrap items-center gap-x-2 gap-y-1 text-caption font-medium">
        {delta && (
          <span className={cn(good === null ? "text-text-secondary" : good ? "text-success-fg" : "text-danger-fg", "tabular")}>
            <span aria-hidden="true">{delta.symbol} </span>
            <span className="sr-only">{delta.direction === "up" ? "Up" : delta.direction === "down" ? "Down" : ""} </span>
            {delta.text}
          </span>
        )}
        {delta && deltaContext && <span className="font-normal text-text-secondary">{deltaContext}</span>}
        {subline && (
          <span className={cn(sublineTone === "warning" ? "text-warning-fg" : sublineTone === "danger" ? "text-danger-fg" : "font-normal text-text-secondary")}>{subline}</span>
        )}
      </div>
      {spark && spark.length > 1 && (
        <div className="mt-3">
          <Sparkline data={spark} label={`${label} trend`} />
        </div>
      )}
    </Link>
  );
}

export function KpiCardSkeleton() {
  return (
    <div className="flex min-w-kpi flex-col rounded-lg border border-border bg-surface p-4 sm:p-5">
      <Skeleton className="h-3 w-24" />
      <Skeleton className="mt-3 h-7 w-32" />
      <Skeleton className="mt-3 h-3 w-28" />
    </div>
  );
}
