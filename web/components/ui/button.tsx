"use client";

import { Slot } from "@radix-ui/react-slot";
import { cva, type VariantProps } from "class-variance-authority";
import { forwardRef, type ButtonHTMLAttributes, type ReactNode } from "react";
import { cn } from "@/lib/utils";
import { Spinner } from "./spinner";
import { Tooltip } from "./tooltip";

export const buttonVariants = cva(
  [
    "relative inline-flex shrink-0 select-none items-center justify-center gap-2 whitespace-nowrap rounded-md font-medium",
    "transition-colors duration-fast ease-out",
    "disabled:pointer-events-none aria-disabled:pointer-events-none",
    "[&_svg]:size-5 [&_svg]:shrink-0",
  ],
  {
    variants: {
      variant: {
        primary:
          "bg-primary-600 text-white hover:bg-primary-700 active:bg-primary-800 disabled:bg-primary-200 disabled:text-white",
        secondary:
          "border border-border bg-surface text-text-primary hover:bg-subtle hover:border-border-strong active:bg-divider disabled:text-text-disabled",
        ghost: "text-text-secondary hover:bg-subtle hover:text-text-primary active:bg-divider disabled:text-text-disabled",
        destructive: "bg-danger-fg text-white hover:brightness-95 active:brightness-90 disabled:opacity-50",
        link: "h-auto rounded-sm px-0 text-primary-600 underline-offset-4 hover:text-primary-700 hover:underline active:text-primary-800 disabled:text-text-disabled",
      },
      size: {
        sm: "h-8 px-3 text-body-sm font-medium [&_svg]:size-4",
        md: "h-10 px-4 text-body font-medium coarse:h-11",
        lg: "h-11 px-5 text-body font-medium",
        icon: "size-10 coarse:size-11",
        "icon-sm": "size-8 [&_svg]:size-4",
      },
    },
    compoundVariants: [{ variant: "link", className: "h-auto px-0 coarse:h-auto" }],
    defaultVariants: { variant: "secondary", size: "md" },
  },
);

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement>, VariantProps<typeof buttonVariants> {
  asChild?: boolean;
  /** Shows a spinner in place of the icon, keeps the label, disables the button. */
  loading?: boolean;
  icon?: ReactNode;
}

export const Button = forwardRef<HTMLButtonElement, ButtonProps>(function Button(
  { className, variant, size, asChild, loading, icon, children, disabled, type, ...props },
  ref,
) {
  const Comp = asChild ? Slot : "button";
  if (asChild) {
    return (
      <Comp ref={ref} className={cn(buttonVariants({ variant, size }), className)} {...props}>
        {children}
      </Comp>
    );
  }
  return (
    <button
      ref={ref}
      type={type ?? "button"}
      className={cn(buttonVariants({ variant, size }), className)}
      disabled={disabled || loading}
      aria-busy={loading || undefined}
      {...props}
    >
      {loading ? <Spinner className={size === "sm" || size === "icon-sm" ? "size-4" : "size-4"} /> : icon}
      {children}
    </button>
  );
});

export interface IconButtonProps extends Omit<ButtonProps, "children" | "icon"> {
  /** Required accessible name; also used as the tooltip. */
  label: string;
  icon: ReactNode;
  tooltip?: boolean;
  tooltipSide?: "top" | "right" | "bottom" | "left";
}

/** 40×40 icon-only button with required aria-label and tooltip (spec 7). */
export const IconButton = forwardRef<HTMLButtonElement, IconButtonProps>(function IconButton(
  { label, icon, tooltip = true, tooltipSide, variant = "ghost", size = "icon", ...props },
  ref,
) {
  const btn = (
    <Button ref={ref} variant={variant} size={size} aria-label={label} {...props}>
      {props.loading ? null : icon}
    </Button>
  );
  return tooltip ? (
    <Tooltip content={label} side={tooltipSide}>
      {btn}
    </Tooltip>
  ) : (
    btn
  );
});
