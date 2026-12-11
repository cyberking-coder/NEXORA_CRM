import { cn } from "@/lib/utils";

export function ProgressBar({ value, max, label, className, tone = "primary" }: { value: number; max: number; label: string; className?: string; tone?: "primary" | "success" }) {
  const pct = max > 0 ? Math.min(100, Math.round((value / max) * 100)) : 0;
  return (
    <div role="progressbar" aria-label={label} aria-valuemin={0} aria-valuemax={100} aria-valuenow={pct} className={cn("h-1.5 w-full overflow-hidden rounded-full bg-divider", className)}>
      <div className={cn("h-full rounded-full", tone === "success" ? "bg-chart-4" : "bg-primary-600")} style={{ width: `${pct}%` }} />
    </div>
  );
}
