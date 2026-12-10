"use client";

import * as SwitchPrimitive from "@radix-ui/react-switch";
import { forwardRef, useId, type ComponentPropsWithoutRef } from "react";
import { cn } from "@/lib/utils";

export const Switch = forwardRef<HTMLButtonElement, ComponentPropsWithoutRef<typeof SwitchPrimitive.Root> & { label?: string }>(function Switch(
  { className, label, id, ...props },
  ref,
) {
  const auto = useId();
  const switchId = id ?? auto;
  const control = (
    <SwitchPrimitive.Root
      ref={ref}
      id={switchId}
      className={cn(
        "relative inline-flex h-5 w-9 shrink-0 cursor-pointer items-center rounded-full border border-transparent bg-border-strong",
        "transition-colors duration-fast ease-out data-[state=checked]:bg-primary-600 disabled:cursor-not-allowed disabled:opacity-50",
        className,
      )}
      {...props}
    >
      <SwitchPrimitive.Thumb className="pointer-events-none block size-4 translate-x-0.5 rounded-full bg-surface transition-transform duration-fast ease-out data-[state=checked]:translate-x-4 motion-reduce:transition-none" />
    </SwitchPrimitive.Root>
  );
  if (!label) return control;
  return (
    <div className="inline-flex min-h-8 items-center gap-2 coarse:min-h-11">
      {control}
      <label htmlFor={switchId} className="cursor-pointer select-none text-body-sm text-text-primary">
        {label}
      </label>
    </div>
  );
});
