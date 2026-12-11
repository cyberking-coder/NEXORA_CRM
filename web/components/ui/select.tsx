"use client";

import { Command } from "cmdk";
import { Check, ChevronDown, X } from "lucide-react";
import { useId, useState, type ReactNode } from "react";
import { cn } from "@/lib/utils";
import { inputBase, useField } from "./field";
import { Popover, PopoverContent, PopoverTrigger } from "./popover";

export interface Option<T extends string = string> {
  value: T;
  label: string;
  description?: string;
  icon?: ReactNode;
}

const SEARCH_THRESHOLD = 8;

function OptionList<T extends string>({
  options,
  isSelected,
  onSelect,
  searchPlaceholder,
  emptyText = "No matches",
  label,
}: {
  options: Option<T>[];
  isSelected: (v: T) => boolean;
  onSelect: (v: T) => void;
  searchPlaceholder?: string;
  emptyText?: string;
  label: string;
}) {
  const searchable = options.length > SEARCH_THRESHOLD;
  return (
    <Command label={label} loop className="flex max-h-80 flex-col">
      {searchable && (
        <div className="border-b border-divider p-1">
          <Command.Input
            placeholder={searchPlaceholder ?? "Search…"}
            aria-label={`Search ${label.toLowerCase()}`}
            className="h-9 w-full rounded-sm bg-transparent px-2 text-body text-text-primary outline-none placeholder:text-text-placeholder"
          />
        </div>
      )}
      <Command.List className="overflow-y-auto p-1 scrollbar-thin">
        <Command.Empty className="px-2 py-3 text-body-sm text-text-secondary">{emptyText}</Command.Empty>
        {options.map((o) => {
          const selected = isSelected(o.value);
          return (
            <Command.Item
              key={o.value}
              value={`${o.label} ${o.value}`}
              onSelect={() => onSelect(o.value)}
              aria-selected={selected}
              className="flex min-h-9 cursor-pointer items-center gap-2 rounded-sm px-2 text-body text-text-primary data-[selected=true]:bg-subtle coarse:min-h-11"
            >
              {o.icon}
              <span className="min-w-0 flex-1">
                <span className="block truncate">{o.label}</span>
                {o.description && <span className="block truncate text-caption font-normal text-text-secondary">{o.description}</span>}
              </span>
              <Check className={cn("size-4 shrink-0 text-primary-600", !selected && "invisible")} strokeWidth={2} aria-hidden="true" />
            </Command.Item>
          );
        })}
      </Command.List>
    </Command>
  );
}

/**
 * Single select (spec 7): searchable when > 8 options, keyboard ↑↓ Enter Esc and type-ahead
 * (cmdk), checkmark on the selected item. Integrates with <Field> for label and errors.
 */
export function Select<T extends string>({
  value,
  onChange,
  options,
  placeholder = "Select…",
  label,
  className,
  disabled,
  size = "md",
  onBlur,
  triggerLabel,
}: {
  value: T | null;
  onChange: (value: T) => void;
  options: Option<T>[];
  placeholder?: string;
  /** Accessible name when not inside a <Field>. */
  label?: string;
  className?: string;
  disabled?: boolean;
  size?: "sm" | "md";
  onBlur?: () => void;
  triggerLabel?: (option: Option<T> | undefined) => ReactNode;
}) {
  const [open, setOpen] = useState(false);
  const field = useField();
  const listId = useId();
  const current = options.find((o) => o.value === value);
  return (
    <Popover
      open={open}
      onOpenChange={(o) => {
        setOpen(o);
        if (!o) onBlur?.();
      }}
    >
      <PopoverTrigger asChild disabled={disabled}>
        <button
          type="button"
          role="combobox"
          aria-expanded={open}
          aria-controls={open ? listId : undefined}
          id={field?.id}
          aria-label={field ? undefined : label}
          aria-describedby={field?.describedBy}
          aria-invalid={field?.invalid || undefined}
          aria-haspopup="listbox"
          className={cn(inputBase, "flex items-center justify-between gap-2 text-left", size === "sm" ? "h-8 text-body-sm" : "h-control", className)}
        >
          <span className={cn("flex min-w-0 items-center gap-2 truncate", !current && "text-text-placeholder")}>
            {triggerLabel ? triggerLabel(current) : (
              <>
                {current?.icon}
                <span className="truncate">{current?.label ?? placeholder}</span>
              </>
            )}
          </span>
          <ChevronDown className="size-4 shrink-0 text-text-secondary" strokeWidth={1.5} aria-hidden="true" />
        </button>
      </PopoverTrigger>
      <PopoverContent id={listId} className="w-[var(--radix-popover-trigger-width)] min-w-56 p-0">
        <OptionList
          label={label ?? "Options"}
          options={options}
          isSelected={(v) => v === value}
          onSelect={(v) => {
            onChange(v);
            setOpen(false);
          }}
        />
      </PopoverContent>
    </Popover>
  );
}

/** Multi-select with chips and "+3" overflow (spec 7). */
export function MultiSelect<T extends string>({
  values,
  onChange,
  options,
  placeholder = "Select…",
  label,
  maxChips = 2,
  className,
}: {
  values: T[];
  onChange: (values: T[]) => void;
  options: Option<T>[];
  placeholder?: string;
  label?: string;
  maxChips?: number;
  className?: string;
}) {
  const [open, setOpen] = useState(false);
  const field = useField();
  const selected = options.filter((o) => values.includes(o.value));
  const toggle = (v: T) => onChange(values.includes(v) ? values.filter((x) => x !== v) : [...values, v]);
  return (
    <Popover open={open} onOpenChange={setOpen}>
      <div className={cn(inputBase, "flex min-h-control items-center gap-1 py-1 pr-1", className)}>
        <PopoverTrigger asChild>
          <button
            type="button"
            id={field?.id}
            aria-label={field ? undefined : label}
            aria-describedby={field?.describedBy}
            aria-haspopup="listbox"
            className="flex min-h-8 min-w-0 flex-1 flex-wrap items-center gap-1 text-left outline-none"
          >
            {selected.length === 0 && <span className="text-text-placeholder">{placeholder}</span>}
            {selected.slice(0, maxChips).map((o) => (
              <span key={o.value} className="inline-flex h-6 max-w-40 items-center rounded-sm bg-neutral-bg px-2 text-caption font-medium text-neutral-fg">
                <span className="truncate">{o.label}</span>
              </span>
            ))}
            {selected.length > maxChips && (
              <span className="inline-flex h-6 items-center rounded-sm bg-primary-100 px-2 text-caption font-medium text-primary-800">+{selected.length - maxChips}</span>
            )}
          </button>
        </PopoverTrigger>
        {selected.length > 0 ? (
          <button type="button" onClick={() => onChange([])} aria-label={`Clear ${label ?? "selection"}`} className="inline-flex size-8 shrink-0 items-center justify-center rounded-sm text-text-secondary hover:bg-subtle">
            <X className="size-4" strokeWidth={1.5} aria-hidden="true" />
          </button>
        ) : (
          <ChevronDown className="mx-2 size-4 shrink-0 text-text-secondary" strokeWidth={1.5} aria-hidden="true" />
        )}
      </div>
      <PopoverContent className="w-[var(--radix-popover-trigger-width)] min-w-56 p-0">
        <OptionList label={label ?? "Options"} options={options} isSelected={(v) => values.includes(v)} onSelect={toggle} />
      </PopoverContent>
    </Popover>
  );
}

/** Option list without a trigger, for use inside filter-chip popovers. */
export function OptionPicker<T extends string>(props: { options: Option<T>[]; values: T[]; onToggle: (v: T) => void; label: string }) {
  return <OptionList label={props.label} options={props.options} isSelected={(v) => props.values.includes(v)} onSelect={props.onToggle} />;
}
