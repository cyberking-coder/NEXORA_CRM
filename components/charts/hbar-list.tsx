import type { ReactNode } from "react";
import { chartColors } from "@/lib/tokens";

/**
 * Horizontal bar list rendered in HTML (accessible text, one accent colour). Used for the
 * pipeline-by-stage, lead funnel and receivables ageing charts.
 */
export function HBarList({ rows, max, color = chartColors.current }: { rows: { key: string; label: ReactNode; value: number; meta?: ReactNode }[]; max?: number; color?: string }) {
  const top = max ?? Math.max(1, ...rows.map((r) => r.value));
  return (
    <ul className="flex flex-col gap-4">
      {rows.map((r) => (
        <li key={r.key}>
          <div className="mb-1.5 flex items-baseline justify-between gap-3 text-body-sm">
            <span className="min-w-0 truncate text-text-primary">{r.label}</span>
            {r.meta && <span className="shrink-0 text-text-secondary tabular">{r.meta}</span>}
          </div>
          <div className="h-2 w-full overflow-hidden rounded-full bg-divider" aria-hidden="true">
            <div className="h-full rounded-full" style={{ width: `${Math.max(r.value > 0 ? 2 : 0, (r.value / top) * 100)}%`, background: color }} />
          </div>
        </li>
      ))}
    </ul>
  );
}
