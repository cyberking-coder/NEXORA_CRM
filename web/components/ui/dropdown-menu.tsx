"use client";

import * as Menu from "@radix-ui/react-dropdown-menu";
import { Check, ChevronRight } from "lucide-react";
import Link from "next/link";
import { forwardRef, type ComponentPropsWithoutRef, type ReactNode } from "react";
import { cn } from "@/lib/utils";

export const DropdownMenu = Menu.Root;
export const DropdownMenuTrigger = Menu.Trigger;
export const DropdownMenuGroup = Menu.Group;
export const DropdownMenuSub = Menu.Sub;
export const DropdownMenuRadioGroup = Menu.RadioGroup;

const panel = "z-dropdown min-w-48 overflow-hidden rounded-md border border-border bg-surface p-1 shadow-popover animate-[pop-in_var(--motion-medium)_ease-out]";
const item = cn(
  "relative flex min-h-9 cursor-pointer select-none items-center gap-2 rounded-sm px-2 text-body text-text-primary outline-none coarse:min-h-11",
  "data-[highlighted]:bg-subtle data-[disabled]:pointer-events-none data-[disabled]:text-text-disabled",
  "[&_svg]:size-4 [&_svg]:shrink-0 [&_svg]:text-text-secondary",
);

export const DropdownMenuContent = forwardRef<HTMLDivElement, ComponentPropsWithoutRef<typeof Menu.Content>>(function DropdownMenuContent(
  { className, sideOffset = 4, align = "end", ...props },
  ref,
) {
  return (
    <Menu.Portal>
      <Menu.Content ref={ref} data-animate sideOffset={sideOffset} align={align} collisionPadding={8} className={cn(panel, className)} {...props} />
    </Menu.Portal>
  );
});

export const DropdownMenuItem = forwardRef<
  HTMLDivElement,
  Omit<ComponentPropsWithoutRef<typeof Menu.Item>, "asChild"> & { icon?: ReactNode; destructive?: boolean; shortcut?: string; href?: string; external?: boolean }
>(function DropdownMenuItem({ className, icon, destructive, shortcut, children, href, external, ...props }, ref) {
  const inner = (
    <>
      {icon}
      <span className="flex-1 truncate">{children}</span>
      {shortcut && <span className="text-caption text-text-secondary">{shortcut}</span>}
    </>
  );
  const cls = cn(item, destructive && "text-danger-fg [&_svg]:text-danger-fg", className);
  if (href) {
    return (
      <Menu.Item ref={ref} className={cls} asChild {...props}>
        {external ? (
          <a href={href} target={href.startsWith("http") ? "_blank" : undefined} rel="noreferrer">
            {inner}
          </a>
        ) : (
          <Link href={href}>{inner}</Link>
        )}
      </Menu.Item>
    );
  }
  return (
    <Menu.Item ref={ref} className={cls} {...props}>
      {inner}
    </Menu.Item>
  );
});

export function DropdownMenuCheckboxItem({ checked, onCheckedChange, children, ...props }: ComponentPropsWithoutRef<typeof Menu.CheckboxItem>) {
  return (
    <Menu.CheckboxItem checked={checked} onCheckedChange={onCheckedChange} className={cn(item, "pl-8")} {...props}>
      <Menu.ItemIndicator className="absolute left-2 inline-flex">
        <Check aria-hidden />
      </Menu.ItemIndicator>
      {children}
    </Menu.CheckboxItem>
  );
}

export function DropdownMenuRadioItem({ children, ...props }: ComponentPropsWithoutRef<typeof Menu.RadioItem>) {
  return (
    <Menu.RadioItem className={cn(item, "pl-8")} {...props}>
      <Menu.ItemIndicator className="absolute left-2 inline-flex">
        <Check aria-hidden />
      </Menu.ItemIndicator>
      {children}
    </Menu.RadioItem>
  );
}

export function DropdownMenuSubTrigger({ children, icon, ...props }: ComponentPropsWithoutRef<typeof Menu.SubTrigger> & { icon?: ReactNode }) {
  return (
    <Menu.SubTrigger className={cn(item, "data-[state=open]:bg-subtle")} {...props}>
      {icon}
      <span className="flex-1 truncate">{children}</span>
      <ChevronRight aria-hidden />
    </Menu.SubTrigger>
  );
}
export function DropdownMenuSubContent(props: ComponentPropsWithoutRef<typeof Menu.SubContent>) {
  return (
    <Menu.Portal>
      <Menu.SubContent data-animate collisionPadding={8} className={cn(panel, "max-h-80 overflow-y-auto")} {...props} />
    </Menu.Portal>
  );
}

export function DropdownMenuLabel({ children, className }: { children: ReactNode; className?: string }) {
  return <Menu.Label className={cn("px-2 py-1.5 text-caption font-medium text-text-secondary", className)}>{children}</Menu.Label>;
}
export function DropdownMenuSeparator() {
  return <Menu.Separator className="-mx-1 my-1 h-px bg-divider" />;
}
