"use client";

import * as TabsPrimitive from "@radix-ui/react-tabs";
import { forwardRef, type ComponentPropsWithoutRef, type ReactNode } from "react";
import { formatCount } from "@/lib/format";
import { cn } from "@/lib/utils";

export const Tabs = TabsPrimitive.Root;
export const TabsContent = forwardRef<HTMLDivElement, ComponentPropsWithoutRef<typeof TabsPrimitive.Content>>(function TabsContent({ className, ...props }, ref) {
  return <TabsPrimitive.Content ref={ref} className={cn("focus-visible:outline-offset-4", className)} {...props} />;
});

/** Underline tabs: 2px indigo active indicator, counts in parentheses (spec 7). */
export const TabsList = forwardRef<HTMLDivElement, ComponentPropsWithoutRef<typeof TabsPrimitive.List>>(function TabsList({ className, ...props }, ref) {
  return <TabsPrimitive.List ref={ref} className={cn("flex min-w-0 gap-6 overflow-x-auto border-b border-border scrollbar-thin", className)} {...props} />;
});

export const TabsTrigger = forwardRef<HTMLButtonElement, ComponentPropsWithoutRef<typeof TabsPrimitive.Trigger> & { count?: number; icon?: ReactNode }>(function TabsTrigger(
  { className, count, children, icon, ...props },
  ref,
) {
  return (
    <TabsPrimitive.Trigger
      ref={ref}
      className={cn(
        "relative -mb-px inline-flex h-10 shrink-0 items-center gap-1.5 whitespace-nowrap border-b-2 border-transparent text-body font-medium text-text-secondary coarse:h-11",
        "transition-colors duration-fast ease-out hover:text-text-primary",
        "data-[state=active]:border-primary-600 data-[state=active]:text-text-primary",
        "disabled:text-text-disabled focus-visible:outline-offset-0",
        className,
      )}
      {...props}
    >
      {icon}
      {children}
      {count !== undefined && <span className="tabular text-text-secondary">({formatCount(count)})</span>}
    </TabsPrimitive.Trigger>
  );
});

/** Link-styled tab bar for URL-driven views (saved views, invoice tabs). */
export function TabLinks<T extends string>({ items, value, onChange, label, className }: { items: { value: T; label: string; count?: number }[]; value: T; onChange: (v: T) => void; label: string; className?: string }) {
  return (
    <Tabs value={value} onValueChange={(v) => onChange(v as T)} className={className}>
      <TabsList aria-label={label}>
        {items.map((i) => (
          // URL-driven: the content below is not a tab panel, so don't point at one.
          <TabsTrigger key={i.value} value={i.value} count={i.count} aria-controls={undefined}>
            {i.label}
          </TabsTrigger>
        ))}
      </TabsList>
    </Tabs>
  );
}
