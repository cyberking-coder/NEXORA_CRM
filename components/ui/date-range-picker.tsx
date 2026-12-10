"use client";

import { CalendarDays } from "lucide-react";
import { useState } from "react";
import { DayPicker, type DateRange as DayRange } from "react-day-picker";
import "react-day-picker/style.css";
import { formatDate } from "@/lib/format";
import { useMediaQuery } from "@/lib/hooks";
import { cn } from "@/lib/utils";
import { Button } from "./button";
import { Popover, PopoverContent, PopoverTrigger } from "./popover";

export interface DateRangeValue {
  from?: string;
  to?: string;
}

const DAY = 86_400_000;
const PRESETS: { label: string; days: number }[] = [
  { label: "Last 7 days", days: 7 },
  { label: "Last 30 days", days: 30 },
  { label: "Last 90 days", days: 90 },
  { label: "Last 12 months", days: 365 },
];

/** Date range picker (spec 7): presets + calendar, en-IN date format, IST display. */
export function DateRangePicker({
  value,
  onChange,
  label = "Custom date range",
  className,
  open: openProp,
  onOpenChange,
  triggerless,
}: {
  value: DateRangeValue;
  onChange: (value: DateRangeValue) => void;
  label?: string;
  className?: string;
  open?: boolean;
  onOpenChange?: (open: boolean) => void;
  triggerless?: boolean;
}) {
  const [openState, setOpenState] = useState(false);
  const open = openProp ?? openState;
  const setOpen = onOpenChange ?? setOpenState;
  const twoMonths = useMediaQuery("(min-width: 640px)");
  const [draft, setDraft] = useState<DayRange | undefined>(value.from ? { from: new Date(value.from), to: value.to ? new Date(value.to) : undefined } : undefined);
  const text = value.from ? `${formatDate(value.from)} – ${value.to ? formatDate(value.to) : "…"}` : "Select dates";

  const apply = (range: DayRange | undefined) => {
    if (!range?.from) return;
    onChange({ from: range.from.toISOString(), to: (range.to ?? range.from).toISOString() });
    setOpen(false);
  };

  return (
    <Popover open={open} onOpenChange={setOpen}>
      <PopoverTrigger asChild>
        <Button variant="secondary" size="sm" className={cn(triggerless && "sr-only", className)} aria-label={`${label}: ${text}`} icon={<CalendarDays strokeWidth={1.5} aria-hidden="true" />}>
          <span className="tabular">{text}</span>
        </Button>
      </PopoverTrigger>
      <PopoverContent align="end" className="flex max-w-[calc(100vw-16px)] flex-col gap-3 p-3 sm:flex-row">
        <ul className="flex flex-wrap gap-1 sm:w-36 sm:flex-col" aria-label="Presets">
          {PRESETS.map((p) => (
            <li key={p.label}>
              <Button
                variant="ghost"
                size="sm"
                className="w-full justify-start"
                onClick={() => {
                  const to = new Date();
                  apply({ from: new Date(to.getTime() - (p.days - 1) * DAY), to });
                }}
              >
                {p.label}
              </Button>
            </li>
          ))}
        </ul>
        <div className="flex flex-col gap-3">
          <DayPicker mode="range" numberOfMonths={twoMonths ? 2 : 1} selected={draft} onSelect={setDraft} disabled={{ after: new Date() }} weekStartsOn={1} defaultMonth={draft?.from ?? new Date(Date.now() - 30 * DAY)} />
          <div className="flex items-center justify-between gap-2 border-t border-divider pt-3">
            <span className="text-body-sm text-text-secondary tabular">{draft?.from ? `${formatDate(draft.from)} – ${draft.to ? formatDate(draft.to) : "…"}` : "Pick a start date"}</span>
            <div className="flex gap-2">
              <Button variant="secondary" size="sm" onClick={() => setOpen(false)}>
                Cancel
              </Button>
              <Button variant="primary" size="sm" disabled={!draft?.from} onClick={() => apply(draft)}>
                Apply
              </Button>
            </div>
          </div>
        </div>
      </PopoverContent>
    </Popover>
  );
}
