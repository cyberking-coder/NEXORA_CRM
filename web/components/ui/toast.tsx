"use client";

import { AlertCircle, CheckCircle2, Info, X } from "lucide-react";
import { toast as sonner, Toaster as SonnerToaster } from "sonner";
import { useMediaQuery } from "@/lib/hooks";
import { TOAST_DURATION_MS } from "@/lib/tokens";
import { cn } from "@/lib/utils";

/** Toaster: bottom-right (bottom-center on mobile), max 3 stacked, z 80 (spec 7). */
export function Toaster() {
  const mobile = useMediaQuery("(max-width: 639px)");
  return (
    <SonnerToaster
      position={mobile ? "bottom-center" : "bottom-right"}
      visibleToasts={3}
      gap={8}
      offset={mobile ? 80 : 24}
      toastOptions={{ unstyled: true, duration: TOAST_DURATION_MS }}
      style={{ zIndex: 80 }}
      containerAriaLabel="Notifications"
    />
  );
}

type Tone = "success" | "error" | "info";
interface ToastOptions {
  description?: string;
  /** Undo for reversible actions. */
  onUndo?: () => void;
  /** Retry for failed actions. */
  onRetry?: () => void;
}

function ToastView({ id, tone, title, description, onUndo, onRetry }: ToastOptions & { id: string | number; tone: Tone; title: string }) {
  const Icon = tone === "success" ? CheckCircle2 : tone === "error" ? AlertCircle : Info;
  return (
    <div
      role={tone === "error" ? "alert" : "status"}
      className="flex w-full items-start gap-3 rounded-md border border-border bg-surface p-3 shadow-modal sm:w-96"
    >
      <Icon className={cn("mt-0.5 size-5 shrink-0", tone === "success" ? "text-success-fg" : tone === "error" ? "text-danger-fg" : "text-info-fg")} strokeWidth={1.5} aria-hidden="true" />
      <div className="min-w-0 flex-1">
        <p className="text-body font-medium text-text-primary">{title}</p>
        {description && <p className="mt-0.5 text-body-sm text-text-secondary">{description}</p>}
      </div>
      {onUndo && (
        <button
          type="button"
          className="h-8 shrink-0 rounded-sm px-2 text-body-sm font-medium text-primary-600 hover:bg-primary-50 hover:text-primary-700"
          onClick={() => {
            sonner.dismiss(id);
            onUndo();
          }}
        >
          Undo
        </button>
      )}
      {onRetry && (
        <button
          type="button"
          className="h-8 shrink-0 rounded-sm px-2 text-body-sm font-medium text-primary-600 hover:bg-primary-50 hover:text-primary-700"
          onClick={() => {
            sonner.dismiss(id);
            onRetry();
          }}
        >
          Retry
        </button>
      )}
      <button type="button" aria-label="Dismiss" onClick={() => sonner.dismiss(id)} className="-m-1 inline-flex size-8 shrink-0 items-center justify-center rounded-sm text-text-secondary hover:bg-subtle hover:text-text-primary">
        <X className="size-4" strokeWidth={1.5} aria-hidden="true" />
      </button>
    </div>
  );
}

function show(tone: Tone, title: string, options: ToastOptions = {}) {
  // Errors persist until closed; everything else auto-dismisses after 4s.
  return sonner.custom((id) => <ToastView id={id} tone={tone} title={title} {...options} />, {
    duration: tone === "error" ? Infinity : TOAST_DURATION_MS,
  });
}

export const toast = {
  success: (title: string, options?: ToastOptions) => show("success", title, options),
  error: (title: string, options?: ToastOptions) => show("error", title, options),
  info: (title: string, options?: ToastOptions) => show("info", title, options),
};
