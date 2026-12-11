import { cva, type VariantProps } from "class-variance-authority";
import type { ReactNode } from "react";
import type { ContactStatus, InvoiceStatus, Priority } from "@/lib/types";
import { cn } from "@/lib/utils";

export const badgeVariants = cva("inline-flex max-w-full items-center gap-1.5 whitespace-nowrap rounded-full px-2 py-0.5 text-caption font-medium", {
  variants: {
    tone: {
      success: "bg-success-bg text-success-fg",
      warning: "bg-warning-bg text-warning-fg",
      danger: "bg-danger-bg text-danger-fg",
      info: "bg-info-bg text-info-fg",
      neutral: "bg-neutral-bg text-neutral-fg",
      indigo: "bg-primary-100 text-primary-800",
      muted: "bg-neutral-bg text-text-secondary",
      count: "bg-primary-600 text-white",
    },
  },
  defaultVariants: { tone: "neutral" },
});
export type BadgeTone = NonNullable<VariantProps<typeof badgeVariants>["tone"]>;

/** Pill badge, 12/16 500, padding 2px 8px, optional 6px dot (spec 7). */
export function Badge({ tone, dot, children, className }: { tone?: BadgeTone; dot?: boolean; children: ReactNode; className?: string }) {
  return (
    <span className={cn(badgeVariants({ tone }), className)}>
      {dot && <span className="size-1.5 shrink-0 rounded-full bg-current" aria-hidden="true" />}
      <span className="truncate">{children}</span>
    </span>
  );
}

export const CONTACT_STATUS_TONE: Record<ContactStatus, BadgeTone> = {
  New: "info",
  Contacted: "neutral",
  Qualified: "indigo",
  Proposal: "warning",
  Customer: "success",
  Lost: "danger",
};
export const INVOICE_STATUS_TONE: Record<InvoiceStatus, BadgeTone> = {
  Draft: "neutral",
  Sent: "info",
  "Partially paid": "warning",
  Paid: "success",
  Overdue: "danger",
  Cancelled: "muted",
};
export const PRIORITY_TONE: Record<Priority, BadgeTone> = { High: "danger", Medium: "warning", Low: "neutral" };

export function ContactStatusBadge({ status }: { status: ContactStatus }) {
  return (
    <Badge tone={CONTACT_STATUS_TONE[status]} dot>
      {status}
    </Badge>
  );
}
export function InvoiceStatusBadge({ status }: { status: InvoiceStatus }) {
  return (
    <Badge tone={INVOICE_STATUS_TONE[status]} dot>
      {status}
    </Badge>
  );
}
export function PriorityBadge({ priority }: { priority: Priority }) {
  return <Badge tone={PRIORITY_TONE[priority]}>{priority}</Badge>;
}
export function CountPill({ count, className, label }: { count: number | string; className?: string; label?: string }) {
  return (
    <span className={cn("inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-neutral-bg px-1.5 text-caption font-medium text-neutral-fg tabular", className)} aria-label={label}>
      {count}
    </span>
  );
}
