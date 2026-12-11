"use client";

import { forwardRef, useId, type InputHTMLAttributes, type ReactNode, type TextareaHTMLAttributes, createContext, useContext } from "react";
import { cn } from "@/lib/utils";

interface FieldContextValue {
  id: string;
  describedBy?: string;
  invalid: boolean;
  required?: boolean;
}
const FieldContext = createContext<FieldContextValue | null>(null);
export const useField = () => useContext(FieldContext);

/**
 * Label above (13/500), helper below (12 secondary), error below (12 danger) linked with
 * aria-describedby + aria-invalid. Required fields show "*" after the label (spec 7).
 */
export function Field({
  label,
  helper,
  error,
  required,
  children,
  className,
  id: idProp,
  hideLabel,
}: {
  label: ReactNode;
  helper?: ReactNode;
  error?: string | null;
  required?: boolean;
  children: ReactNode;
  className?: string;
  id?: string;
  hideLabel?: boolean;
}) {
  const auto = useId();
  const id = idProp ?? `f${auto}`;
  const helperId = helper ? `${id}-helper` : undefined;
  const errorId = error ? `${id}-error` : undefined;
  const describedBy = [errorId, helperId].filter(Boolean).join(" ") || undefined;
  return (
    <FieldContext.Provider value={{ id, describedBy, invalid: !!error, required }}>
      <div className={cn("flex min-w-0 flex-col gap-1", className)}>
        <label htmlFor={id} className={cn("text-body-sm font-medium text-text-primary", hideLabel && "sr-only")}>
          {label}
          {required && (
            <span className="text-danger-fg" aria-hidden="true">
              {" "}
              *
            </span>
          )}
        </label>
        {children}
        {error ? (
          <p id={errorId} className="text-caption font-medium text-danger-fg">
            {error}
          </p>
        ) : helper ? (
          <p id={helperId} className="text-caption font-normal text-text-secondary">
            {helper}
          </p>
        ) : null}
      </div>
    </FieldContext.Provider>
  );
}

export const inputBase = cn(
  "w-full min-w-0 rounded-md border border-border bg-surface px-3 text-body text-text-primary",
  "transition-colors duration-fast ease-out",
  "hover:border-border-strong",
  "focus-visible:border-primary-400 focus:outline-none focus-visible:outline-2 focus-visible:outline-offset-0 focus-visible:outline-primary-400",
  "disabled:cursor-not-allowed disabled:bg-subtle disabled:text-text-disabled",
  "aria-[invalid=true]:border-danger-fg",
);

export interface InputProps extends InputHTMLAttributes<HTMLInputElement> {
  /** Prefix such as "₹" or "+91". */
  prefix?: string;
  invalid?: boolean;
}

export const Input = forwardRef<HTMLInputElement, InputProps>(function Input({ className, prefix, invalid, id, ...props }, ref) {
  const field = useField();
  const inputEl = (
    <input
      ref={ref}
      id={id ?? field?.id}
      aria-describedby={field?.describedBy}
      aria-invalid={invalid || field?.invalid || undefined}
      aria-required={field?.required || undefined}
      className={cn(inputBase, "h-control", prefix && "rounded-l-none", className)}
      {...props}
    />
  );
  if (!prefix) return inputEl;
  return (
    <div className="flex min-w-0">
      <span className="inline-flex h-control items-center rounded-l-md border border-r-0 border-border bg-subtle px-3 text-body text-text-secondary" aria-hidden="true">
        {prefix}
      </span>
      {inputEl}
    </div>
  );
});

export const Textarea = forwardRef<HTMLTextAreaElement, TextareaHTMLAttributes<HTMLTextAreaElement> & { invalid?: boolean }>(function Textarea(
  { className, invalid, id, ...props },
  ref,
) {
  const field = useField();
  return (
    <textarea
      ref={ref}
      id={id ?? field?.id}
      aria-describedby={field?.describedBy}
      aria-invalid={invalid || field?.invalid || undefined}
      className={cn(inputBase, "min-h-20 resize-y py-2", className)}
      {...props}
    />
  );
});

/** Error summary shown at the top of long forms on submit (spec 11). */
export function ErrorSummary({ errors, title = "Please fix the following" }: { errors: { field: string; message: string; id?: string }[]; title?: string }) {
  if (!errors.length) return null;
  return (
    <div role="alert" tabIndex={-1} className="rounded-md bg-danger-bg p-3 text-body-sm text-danger-fg">
      <p className="font-semibold">{title}</p>
      <ul className="mt-1 list-disc pl-5">
        {errors.map((e) => (
          <li key={e.field}>{e.id ? <a href={`#${e.id}`} className="underline underline-offset-2">{e.message}</a> : e.message}</li>
        ))}
      </ul>
    </div>
  );
}
