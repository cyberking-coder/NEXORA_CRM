import { cn, hashString, initials } from "@/lib/utils";

const TINTS = [
  "bg-primary-100 text-primary-800",
  "bg-info-bg text-info-fg",
  "bg-success-bg text-success-fg",
  "bg-warning-bg text-warning-fg",
  "bg-neutral-bg text-neutral-fg",
  "bg-danger-bg text-danger-fg",
];
const SIZES = {
  24: "size-6 text-caption tracking-tight",
  32: "size-8 text-caption",
  40: "size-10 text-body-sm font-medium",
  56: "size-14 text-metric",
} as const;

/**
 * Initials on a tinted background; colour is deterministic from the name (spec 7).
 * Renders role="img" with the person's name as its accessible label.
 */
export function Avatar({ name, size = 32, className, decorative }: { name: string; size?: keyof typeof SIZES; className?: string; decorative?: boolean }) {
  const tint = TINTS[hashString(name) % TINTS.length];
  return (
    <span
      role={decorative ? undefined : "img"}
      aria-label={decorative ? undefined : name}
      aria-hidden={decorative || undefined}
      className={cn("inline-flex shrink-0 select-none items-center justify-center rounded-full font-semibold", SIZES[size], tint, className)}
    >
      {initials(name)}
    </span>
  );
}

/** Square initials block for companies (radius 8). */
export function CompanyMark({ name, className }: { name: string; className?: string }) {
  const tint = TINTS[hashString(name) % TINTS.length];
  return (
    <span aria-hidden="true" className={cn("inline-flex size-10 shrink-0 items-center justify-center rounded-md text-body-sm font-semibold", tint, className)}>
      {initials(name)}
    </span>
  );
}
