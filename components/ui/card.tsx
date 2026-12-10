import type { HTMLAttributes, ReactNode } from "react";
import { cn } from "@/lib/utils";

/** White surface, 1px border, radius 12, no shadow (spec 4.10). */
export function Card({ className, as: As = "section", ...props }: HTMLAttributes<HTMLElement> & { as?: "section" | "div" | "article" }) {
  return <As className={cn("min-w-0 rounded-lg border border-border bg-surface", className)} {...props} />;
}

export function CardHeader({
  title,
  titleId,
  description,
  actions,
  className,
  level = 2,
}: {
  title: ReactNode;
  titleId?: string;
  description?: ReactNode;
  actions?: ReactNode;
  className?: string;
  level?: 2 | 3;
}) {
  const H = level === 2 ? "h2" : "h3";
  return (
    <div className={cn("flex min-h-8 flex-wrap items-start justify-between gap-x-4 gap-y-2 px-4 pt-4 sm:px-5 sm:pt-5", className)}>
      <div className="min-w-0">
        <H id={titleId} className={cn(level === 2 ? "text-h2" : "text-h3", "text-text-primary")}>
          {title}
        </H>
        {description && <p className="mt-0.5 text-body-sm text-text-secondary">{description}</p>}
      </div>
      {actions && <div className="flex shrink-0 items-center gap-2">{actions}</div>}
    </div>
  );
}

export function CardBody({ className, ...props }: HTMLAttributes<HTMLDivElement>) {
  return <div className={cn("p-4 sm:p-5", className)} {...props} />;
}
