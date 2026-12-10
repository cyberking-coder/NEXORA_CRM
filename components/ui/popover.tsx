"use client";

import * as PopoverPrimitive from "@radix-ui/react-popover";
import { forwardRef, type ComponentPropsWithoutRef } from "react";
import { cn } from "@/lib/utils";

export const Popover = PopoverPrimitive.Root;
export const PopoverTrigger = PopoverPrimitive.Trigger;
export const PopoverAnchor = PopoverPrimitive.Anchor;
export const PopoverClose = PopoverPrimitive.Close;

export const PopoverContent = forwardRef<HTMLDivElement, ComponentPropsWithoutRef<typeof PopoverPrimitive.Content>>(function PopoverContent(
  { className, align = "start", sideOffset = 4, ...props },
  ref,
) {
  return (
    <PopoverPrimitive.Portal>
      <PopoverPrimitive.Content
        ref={ref}
        data-animate
        align={align}
        sideOffset={sideOffset}
        collisionPadding={8}
        className={cn("z-dropdown rounded-md border border-border bg-surface shadow-popover animate-[pop-in_var(--motion-medium)_ease-out] focus:outline-none", className)}
        {...props}
      />
    </PopoverPrimitive.Portal>
  );
});
