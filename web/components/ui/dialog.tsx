"use client";

import * as DialogPrimitive from "@radix-ui/react-dialog";
import { X } from "lucide-react";
import { useRef, type ReactNode } from "react";
import { cn } from "@/lib/utils";
import { Button } from "./button";

const WIDTHS = { sm: "max-w-modal-sm", md: "max-w-modal-md", lg: "max-w-modal-lg" } as const;

function Overlay() {
  return <DialogPrimitive.Overlay data-animate className="fixed inset-0 z-modal bg-overlay animate-[fade-in_var(--motion-slow)_ease-out]" />;
}

/**
 * Modal dialog (spec 7): 480 form / 640 large form / 420 confirm. Radix provides the focus
 * trap, Esc to close, focus return to the trigger, scroll lock and role="dialog" aria-modal.
 */
export function Modal({
  open,
  onOpenChange,
  title,
  description,
  children,
  footer,
  size = "md",
  onInteractOutside,
  initialFocusRef,
  className,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: ReactNode;
  description?: ReactNode;
  children?: ReactNode;
  footer?: ReactNode;
  size?: keyof typeof WIDTHS;
  /** Return false (via preventDefault) to keep the modal open, e.g. unsaved changes. */
  onInteractOutside?: (e: Event) => void;
  initialFocusRef?: React.RefObject<HTMLElement | null>;
  className?: string;
}) {
  return (
    <DialogPrimitive.Root open={open} onOpenChange={onOpenChange}>
      <DialogPrimitive.Portal>
        <Overlay />
        <div className="fixed inset-0 z-modal flex items-end justify-center p-0 sm:items-center sm:p-6">
          <DialogPrimitive.Content
            data-animate
            onInteractOutside={onInteractOutside}
            onEscapeKeyDown={onInteractOutside}
            onOpenAutoFocus={(e) => {
              if (initialFocusRef?.current) {
                e.preventDefault();
                initialFocusRef.current.focus();
              }
            }}
            {...(description ? {} : { "aria-describedby": undefined })}
            className={cn(
              "flex max-h-[min(90dvh,800px)] w-full flex-col rounded-t-lg bg-surface shadow-modal sm:rounded-lg",
              "animate-[pop-in_var(--motion-slow)_ease-out] focus:outline-none",
              WIDTHS[size],
              className,
            )}
          >
            <div className="flex items-start justify-between gap-4 border-b border-divider px-5 py-4">
              <div className="min-w-0">
                <DialogPrimitive.Title className="text-h2 text-text-primary">{title}</DialogPrimitive.Title>
                {description && <DialogPrimitive.Description className="mt-1 text-body-sm text-text-secondary">{description}</DialogPrimitive.Description>}
              </div>
              <DialogPrimitive.Close asChild>
                <Button variant="ghost" size="icon-sm" aria-label="Close" className="-mr-2 -mt-1 coarse:size-11">
                  <X strokeWidth={1.5} aria-hidden="true" />
                </Button>
              </DialogPrimitive.Close>
            </div>
            {children && <div className="min-h-0 flex-1 overflow-y-auto px-5 py-4 scrollbar-thin">{children}</div>}
            {footer && <div className="flex flex-wrap items-center justify-end gap-2 border-t border-divider px-5 py-4">{footer}</div>}
          </DialogPrimitive.Content>
        </div>
      </DialogPrimitive.Portal>
    </DialogPrimitive.Root>
  );
}

/**
 * Confirmation dialog (spec 7): 420 wide; title names the action and object; body states the
 * consequence; destructive button repeats the verb; Cancel is focused by default.
 */
export function ConfirmDialog({
  open,
  onOpenChange,
  title,
  body,
  confirmLabel,
  cancelLabel = "Cancel",
  onConfirm,
  destructive = true,
  loading,
  children,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  body: ReactNode;
  confirmLabel: string;
  cancelLabel?: string;
  onConfirm: () => void;
  destructive?: boolean;
  loading?: boolean;
  children?: ReactNode;
}) {
  const cancelRef = useRef<HTMLButtonElement>(null);
  return (
    <Modal
      open={open}
      onOpenChange={onOpenChange}
      size="sm"
      title={title}
      initialFocusRef={destructive ? cancelRef : undefined}
      footer={
        <>
          <Button ref={cancelRef} variant="secondary" onClick={() => onOpenChange(false)} disabled={loading}>
            {cancelLabel}
          </Button>
          <Button variant={destructive ? "destructive" : "primary"} onClick={onConfirm} loading={loading}>
            {confirmLabel}
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4 text-body text-text-secondary">
        <div>{body}</div>
        {children}
      </div>
    </Modal>
  );
}
