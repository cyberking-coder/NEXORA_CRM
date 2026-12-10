"use client";

import * as TooltipPrimitive from "@radix-ui/react-tooltip";
import type { ReactNode } from "react";
import { cn } from "@/lib/utils";

export const TooltipProvider = ({ children }: { children: ReactNode }) => (
  <TooltipPrimitive.Provider delayDuration={200} skipDelayDuration={100}>
    {children}
  </TooltipPrimitive.Provider>
);

/** Dark tooltip, white 12px text, 200ms delay (spec 7). Shown on hover and focus. */
export function Tooltip({
  content,
  children,
  side = "top",
  align = "center",
  disabled,
}: {
  content: ReactNode;
  children: ReactNode;
  side?: "top" | "right" | "bottom" | "left";
  align?: "start" | "center" | "end";
  disabled?: boolean;
}) {
  if (disabled || !content) return <>{children}</>;
  return (
    <TooltipPrimitive.Root>
      <TooltipPrimitive.Trigger asChild>{children}</TooltipPrimitive.Trigger>
      <TooltipPrimitive.Portal>
        <TooltipPrimitive.Content
          side={side}
          align={align}
          sideOffset={6}
          collisionPadding={8}
          data-animate
          className={cn(
            "z-tooltip max-w-[280px] rounded-md bg-text-primary px-2 py-1 text-caption font-medium text-white",
            "animate-[fade-in_var(--motion-medium)_ease-out]",
          )}
        >
          {content}
        </TooltipPrimitive.Content>
      </TooltipPrimitive.Portal>
    </TooltipPrimitive.Root>
  );
}
