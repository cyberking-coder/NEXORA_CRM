import { cn } from "@/lib/utils";

/** Skeleton block. Shimmer is disabled under prefers-reduced-motion (globals.css). */
export function Skeleton({ className }: { className?: string }) {
  return <div className={cn("skeleton rounded-md", className)} aria-hidden="true" />;
}

/** Wraps skeleton layouts: invisible until shown (200ms delay), but still reserving space. */
export function SkeletonGroup({ visible, label = "Loading", children, className }: { visible: boolean; label?: string; children: React.ReactNode; className?: string }) {
  return (
    <div className={cn(!visible && "invisible", className)} role="status" aria-live="polite" aria-busy="true">
      <span className="sr-only">{label}</span>
      {children}
    </div>
  );
}

export function SkeletonText({ lines = 2, className }: { lines?: number; className?: string }) {
  return (
    <div className={cn("flex flex-col gap-2", className)}>
      {Array.from({ length: lines }, (_, i) => (
        <Skeleton key={i} className={cn("h-3", i === lines - 1 ? "w-3/5" : "w-full")} />
      ))}
    </div>
  );
}
