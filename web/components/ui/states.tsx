import { AlertCircle, Lock, SearchX, type LucideIcon } from "lucide-react";
import type { ReactNode } from "react";
import type { ApiError } from "@/lib/api";
import { cn } from "@/lib/utils";
import { Button } from "./button";

/**
 * Empty state (spec 7): centred 40px line icon, title 16/600, one sentence 13/18 secondary,
 * ONE primary action, optional secondary link. Max width 360px.
 */
export function EmptyState({
  icon: Icon,
  title,
  description,
  action,
  secondary,
  className,
  compact,
}: {
  icon: LucideIcon;
  title: string;
  description?: string;
  action?: ReactNode;
  secondary?: ReactNode;
  className?: string;
  compact?: boolean;
}) {
  return (
    <div className={cn("mx-auto flex max-w-empty flex-col items-center px-4 text-center", compact ? "py-8" : "py-12", className)}>
      <Icon className="size-10 text-text-secondary" strokeWidth={1.5} aria-hidden="true" />
      <h3 className="mt-3 text-h2 text-text-primary">{title}</h3>
      {description && <p className="mt-1 text-body-sm text-text-secondary">{description}</p>}
      {(action || secondary) && (
        <div className="mt-4 flex flex-col items-center gap-2">
          {action}
          {secondary}
        </div>
      )}
    </div>
  );
}

/** Filtered-empty: "No results for '{query}'" + Clear filters (spec 9). */
export function FilteredEmpty({ query, onClear, className }: { query?: string; onClear: () => void; className?: string }) {
  return (
    <EmptyState
      icon={SearchX}
      className={className}
      title={query ? `No results for ‘${query}’` : "No results match these filters"}
      description="Try a different search or remove some filters."
      action={
        <Button variant="secondary" onClick={onClear}>
          Clear filters
        </Button>
      }
    />
  );
}

/**
 * Error state (spec 9): "Couldn't load {thing}." + Retry. Details go to the console only.
 * Renders the no-permission message when the error is a permission error.
 */
export function ErrorState({ thing, onRetry, error, module, className, compact }: { thing: string; onRetry: () => void; error?: ApiError | null; module?: string; className?: string; compact?: boolean }) {
  if (error?.code === "forbidden") return <NoPermission module={module ?? thing} className={className} />;
  return (
    <div role="alert" className={cn("mx-auto flex max-w-empty flex-col items-center px-4 text-center", compact ? "py-6" : "py-12", className)}>
      <AlertCircle className="size-10 text-danger-fg" strokeWidth={1.5} aria-hidden="true" />
      <h3 className="mt-3 text-h2 text-text-primary">Couldn’t load {thing}.</h3>
      <p className="mt-1 text-body-sm text-text-secondary">Check your connection and try again.</p>
      <Button variant="secondary" className="mt-4" onClick={onRetry}>
        Retry
      </Button>
    </div>
  );
}

export function NoPermission({ module, className }: { module: string; className?: string }) {
  return (
    <div className={cn("mx-auto flex max-w-empty flex-col items-center px-4 py-12 text-center", className)}>
      <Lock className="size-10 text-text-secondary" strokeWidth={1.5} aria-hidden="true" />
      <h3 className="mt-3 text-h2 text-text-primary">You don’t have access to {module}.</h3>
      <p className="mt-1 text-body-sm text-text-secondary">Ask an admin.</p>
    </div>
  );
}
