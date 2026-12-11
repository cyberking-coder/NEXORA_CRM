"use client";

import type { TooltipProps } from "recharts";

/** Shared chart tooltip: exact formatted values (spec 7). */
export function ChartTooltip({
  active,
  payload,
  label,
  formatLabel,
  formatValue,
}: TooltipProps<number, string> & { formatLabel?: (label: string) => string; formatValue: (v: number) => string }) {
  if (!active || !payload?.length) return null;
  return (
    <div className="min-w-40 rounded-md border border-border bg-surface px-3 py-2 text-body-sm shadow-popover">
      <p className="mb-1 font-medium text-text-primary">{formatLabel ? formatLabel(String(label)) : label}</p>
      <ul className="flex flex-col gap-1">
        {payload.map((p) => (
          <li key={String(p.dataKey)} className="flex items-center justify-between gap-4">
            <span className="flex items-center gap-1.5 text-text-secondary">
              <span className="size-2 rounded-full" style={{ background: (p.payload as Record<string, string>)?.__color ?? p.color }} aria-hidden="true" />
              {p.name}
            </span>
            <span className="font-medium text-text-primary tabular">{formatValue(Number(p.value))}</span>
          </li>
        ))}
      </ul>
    </div>
  );
}
