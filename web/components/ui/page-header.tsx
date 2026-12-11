import { ChevronRight } from "lucide-react";
import Link from "next/link";
import type { ReactNode } from "react";
import { cn } from "@/lib/utils";

/**
 * Page header (spec 6.3): breadcrumb (detail pages) → H1 → optional one-line description →
 * right-aligned actions (secondary first, ONE primary last).
 */
export function PageHeader({
  title,
  description,
  actions,
  breadcrumb,
  className,
  titleSuffix,
}: {
  title: ReactNode;
  description?: ReactNode;
  actions?: ReactNode;
  breadcrumb?: { label: string; href?: string }[];
  className?: string;
  titleSuffix?: ReactNode;
}) {
  return (
    <header className={cn("mb-6 flex min-h-page-header flex-col gap-4 lg:flex-row lg:items-end lg:justify-between", className)}>
      <div className="min-w-0">
        {breadcrumb && (
          <nav aria-label="Breadcrumb" className="mb-1">
            <ol className="flex flex-wrap items-center gap-1 text-body-sm text-text-secondary">
              {breadcrumb.map((b, i) => (
                <li key={b.label} className="flex min-w-0 items-center gap-1">
                  {i > 0 && <ChevronRight className="size-4 shrink-0" strokeWidth={1.5} aria-hidden="true" />}
                  {b.href ? (
                    <Link href={b.href} className="rounded-sm hover:text-text-primary hover:underline">
                      {b.label}
                    </Link>
                  ) : (
                    <span aria-current="page" className="truncate text-text-primary">
                      {b.label}
                    </span>
                  )}
                </li>
              ))}
            </ol>
          </nav>
        )}
        <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
          <h1 className="text-h1 text-text-primary">{title}</h1>
          {titleSuffix}
        </div>
        {description && <p className="mt-1 text-body-sm text-text-secondary">{description}</p>}
      </div>
      {actions && <div className="flex flex-wrap items-center gap-2 lg:justify-end">{actions}</div>}
    </header>
  );
}
