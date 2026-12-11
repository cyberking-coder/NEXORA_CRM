"use client";

import { Table2, ChartColumn } from "lucide-react";
import { useId, useState, type ReactNode } from "react";
import { cn } from "@/lib/utils";
import { Button } from "./button";
import { Card } from "./card";

export interface ChartDataTable {
  columns: { label: string; align?: "left" | "right" }[];
  rows: ReactNode[][];
}

/**
 * Chart card (spec 7): H2 title, unit note top-right ("₹ lakh"), legend top-left when > 1
 * series, aria-label summary, and a "View data" table toggle. One chart per card.
 */
export function ChartCard({
  title,
  unit,
  summary,
  legend,
  controls,
  children,
  data,
  footer,
  className,
  headerAction,
  empty,
}: {
  title: string;
  unit?: string;
  /** Screen-reader summary of what the chart shows. */
  summary: string;
  legend?: { label: string; color: string }[];
  controls?: ReactNode;
  children: ReactNode;
  data: ChartDataTable;
  footer?: ReactNode;
  className?: string;
  headerAction?: ReactNode;
  /** The chart has no data and children is an empty state (with real controls): don't wrap it as an image. */
  empty?: boolean;
}) {
  const [showTable, setShowTable] = useState(false);
  const id = useId();
  return (
    <Card className={cn("flex flex-col", className)} aria-labelledby={`${id}-title`}>
      <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 px-4 pt-4 sm:px-5 sm:pt-5">
        <h2 id={`${id}-title`} className="text-h2 text-text-primary">
          {title}
        </h2>
        <div className="flex items-center gap-2">
          {headerAction}
          {!empty && (
            <Button
              variant="ghost"
              size="sm"
              aria-pressed={showTable}
              onClick={() => setShowTable((s) => !s)}
              icon={showTable ? <ChartColumn strokeWidth={1.5} aria-hidden="true" /> : <Table2 strokeWidth={1.5} aria-hidden="true" />}
            >
              {showTable ? "View chart" : "View data"}
            </Button>
          )}
        </div>
      </div>
      {(controls || legend || unit) && (
        <div className="mt-3 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 sm:px-5">
          <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
            {legend && legend.length > 1 && (
              <ul className="flex flex-wrap items-center gap-x-4 gap-y-1" aria-label="Legend">
                {legend.map((l) => (
                  <li key={l.label} className="flex items-center gap-1.5 text-caption text-text-secondary">
                    <span className="size-2 rounded-full" style={{ background: l.color }} aria-hidden="true" />
                    {l.label}
                  </li>
                ))}
              </ul>
            )}
            {controls}
          </div>
          {unit && <span className="ml-auto text-caption text-text-secondary">{unit}</span>}
        </div>
      )}
      <div className="flex-1 px-2 pb-4 pt-2 sm:px-3 sm:pb-5">
        {showTable ? (
          <div className="max-h-72 overflow-auto px-2 scrollbar-thin" tabIndex={0} role="region" aria-label={`${title} data`}>
            <table className="w-full text-body-sm">
              <caption className="sr-only">{title} data</caption>
              <thead>
                <tr>
                  {data.columns.map((c) => (
                    <th key={c.label} scope="col" className={cn("h-9 border-b border-border px-2 text-caption font-medium text-text-secondary", c.align === "right" ? "text-right" : "text-left")}>
                      {c.label}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {data.rows.map((r, i) => (
                  <tr key={i}>
                    {r.map((cell, j) => (
                      <td key={j} className={cn("h-9 border-b border-divider px-2 tabular", data.columns[j]?.align === "right" ? "text-right" : "text-left")}>
                        {cell}
                      </td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : empty ? (
          <div>{children}</div>
        ) : (
          <figure role="img" aria-label={summary} className="m-0">
            {children}
          </figure>
        )}
      </div>
      {footer && <div className="border-t border-divider px-4 py-3 text-body-sm text-text-secondary sm:px-5">{footer}</div>}
    </Card>
  );
}

export function ChartSkeleton({ height = 240 }: { height?: number }) {
  return (
    <div className="flex items-end gap-3 px-3" style={{ height }} aria-hidden="true">
      {[50, 70, 45, 80, 60, 90].map((h, i) => (
        <div key={i} className="flex h-full flex-1 items-end">
          <div className="skeleton w-full rounded-sm" style={{ height: `${h}%` }} />
        </div>
      ))}
    </div>
  );
}
