"use client";

import { ChevronDown, SlidersHorizontal, X } from "lucide-react";
import { useState, type ReactNode } from "react";
import { useMediaQuery } from "@/lib/hooks";
import { cn } from "@/lib/utils";
import { Button } from "./button";
import { Drawer } from "./drawer";
import { Popover, PopoverContent, PopoverTrigger } from "./popover";
import { OptionPicker, type Option } from "./select";

/** Filter chip (spec 7) — opens a multi-select popover. Shows the count of active values. */
export function FilterChip<T extends string>({ label, options, values, onChange }: { label: string; options: Option<T>[]; values: T[]; onChange: (values: T[]) => void }) {
  const active = values.length > 0;
  const summary = active ? (values.length === 1 ? options.find((o) => o.value === values[0])?.label : `${values.length} selected`) : null;
  return (
    <Popover>
      <PopoverTrigger asChild>
        <button
          type="button"
          className={cn(
            "inline-flex h-8 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full border px-3 text-body-sm font-medium transition-colors duration-fast ease-out coarse:h-11",
            active ? "border-primary-200 bg-primary-50 text-primary-800" : "border-border bg-surface text-text-secondary hover:border-border-strong hover:text-text-primary",
          )}
          aria-label={active ? `${label}: ${summary}` : `Filter by ${label.toLowerCase()}`}
        >
          {label}
          {summary && <span className="max-w-32 truncate font-normal">: {summary}</span>}
          <ChevronDown className="size-4" strokeWidth={1.5} aria-hidden="true" />
        </button>
      </PopoverTrigger>
      <PopoverContent className="w-64 p-0">
        <OptionPicker label={label} options={options} values={values} onToggle={(v) => onChange(values.includes(v) ? values.filter((x) => x !== v) : [...values, v])} />
        {active && (
          <div className="border-t border-divider p-1">
            <Button variant="ghost" size="sm" className="w-full" onClick={() => onChange([])}>
              Clear {label.toLowerCase()}
            </Button>
          </div>
        )}
      </PopoverContent>
    </Popover>
  );
}

/** Active filters as removable chips + "Clear all" (spec 7). */
export function ActiveFilters({ chips, onClearAll }: { chips: { key: string; label: string; onRemove: () => void }[]; onClearAll: () => void }) {
  if (!chips.length) return null;
  return (
    <div className="flex flex-wrap items-center gap-2" aria-label="Active filters" role="group">
      {chips.map((c) => (
        <span key={c.key} className="inline-flex h-7 items-center gap-1 rounded-full bg-neutral-bg pl-3 pr-1 text-caption font-medium text-neutral-fg">
          {c.label}
          <button type="button" onClick={c.onRemove} aria-label={`Remove filter ${c.label}`} className="inline-flex size-6 items-center justify-center rounded-full hover:bg-border coarse:size-8">
            <X className="size-3" strokeWidth={2} aria-hidden="true" />
          </button>
        </span>
      ))}
      <Button variant="link" size="sm" onClick={onClearAll}>
        Clear all
      </Button>
    </div>
  );
}

/**
 * "More filters" drawer: right drawer 360px with grouped fields and a sticky footer with
 * Reset (ghost) and Apply (primary). Full-screen sheet on mobile (spec 10).
 */
export function FilterDrawer({ children, onApply, onReset, activeCount }: { children: ReactNode; onApply: () => void; onReset: () => void; activeCount?: number }) {
  const [open, setOpen] = useState(false);
  const mobile = useMediaQuery("(max-width: 639px)");
  return (
    <>
      <Button variant="secondary" size="sm" onClick={() => setOpen(true)} icon={<SlidersHorizontal strokeWidth={1.5} aria-hidden="true" />}>
        More filters{activeCount ? ` (${activeCount})` : ""}
      </Button>
      <Drawer
        open={open}
        onOpenChange={setOpen}
        title="Filters"
        side="right"
        widthClass={mobile ? "max-w-none" : "sm:max-w-filter-drawer"}
        footer={
          <>
            <Button variant="ghost" onClick={onReset}>
              Reset
            </Button>
            <Button
              variant="primary"
              onClick={() => {
                onApply();
                setOpen(false);
              }}
            >
              Apply
            </Button>
          </>
        }
      >
        <div className="flex flex-col gap-6">{children}</div>
      </Drawer>
    </>
  );
}

export function FilterGroup({ title, children }: { title: string; children: ReactNode }) {
  return (
    <fieldset className="flex flex-col gap-3">
      <legend className="mb-2 text-h3 text-text-primary">{title}</legend>
      {children}
    </fieldset>
  );
}
