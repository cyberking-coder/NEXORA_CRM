"use client";

import * as DialogPrimitive from "@radix-ui/react-dialog";
import { X } from "lucide-react";
import type { ReactNode } from "react";
import { cn } from "@/lib/utils";
import { Button } from "./button";

type Side = "right" | "left" | "bottom";
const SIDE_CLASS: Record<Side, string> = {
  right: "inset-y-0 right-0 h-full w-full animate-[slide-in-right_var(--motion-slow)_ease-out] sm:border-l sm:border-border",
  left: "inset-y-0 left-0 h-full w-full animate-[slide-in-left_var(--motion-slow)_ease-out]",
  bottom: "inset-x-0 bottom-0 max-h-[85dvh] w-full rounded-t-lg animate-[slide-in-up_var(--motion-slow)_ease-out]",
};

/** Drawer / sheet (z 60). Same accessibility guarantees as Modal (Radix Dialog). */
export function Drawer({
  open,
  onOpenChange,
  title,
  description,
  children,
  footer,
  side = "right",
  widthClass = "sm:max-w-filter-drawer",
  hideHeader,
  className,
  bodyClassName,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: ReactNode;
  description?: ReactNode;
  children: ReactNode;
  footer?: ReactNode;
  side?: Side;
  widthClass?: string;
  hideHeader?: boolean;
  className?: string;
  bodyClassName?: string;
}) {
  return (
    <DialogPrimitive.Root open={open} onOpenChange={onOpenChange}>
      <DialogPrimitive.Portal>
        <DialogPrimitive.Overlay data-animate className="fixed inset-0 z-drawer bg-overlay animate-[fade-in_var(--motion-slow)_ease-out]" />
        <DialogPrimitive.Content
          data-animate
          {...(description ? {} : { "aria-describedby": undefined })}
          className={cn("fixed z-drawer flex flex-col bg-surface shadow-modal focus:outline-none", SIDE_CLASS[side], side !== "bottom" && widthClass, className)}
        >
          <div className={cn("flex items-start justify-between gap-4 border-b border-divider px-5 py-4", hideHeader && "absolute right-0 top-0 z-10 border-0 p-0 pr-3 pt-4 [&>div:first-child]:sr-only")}>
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
          <div className={cn("min-h-0 flex-1 overflow-y-auto px-5 py-4 scrollbar-thin", bodyClassName)}>{children}</div>
          {footer && <div className="sticky bottom-0 flex items-center justify-end gap-2 border-t border-divider bg-surface px-5 py-4">{footer}</div>}
        </DialogPrimitive.Content>
      </DialogPrimitive.Portal>
    </DialogPrimitive.Root>
  );
}
