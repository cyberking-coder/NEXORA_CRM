import { cn } from "@/lib/utils";

/** Logo mark: 28px square, radius 8, indigo 600, white "N" + "NEXORA" wordmark (spec 6.1). */
export function Logo({ collapsed, className }: { collapsed?: boolean; className?: string }) {
  return (
    <span className={cn("flex items-center gap-3", className)}>
      <span className="inline-flex size-7 shrink-0 items-center justify-center rounded-md bg-primary-600 text-body font-bold text-white" aria-hidden="true">
        N
      </span>
      <span className={cn("text-h2 font-bold tracking-[0.08em] text-white", collapsed && "sr-only")}>NEXORA</span>
    </span>
  );
}
