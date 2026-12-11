"use client";

import { useMemo, useState } from "react";
import type { DateRange, RangeKey } from "@/lib/api";
import { useUrlState } from "@/lib/hooks";
import { DateRangePicker } from "./date-range-picker";
import { SegmentedControl } from "./segmented-control";

export const RANGE_OPTIONS: { value: RangeKey; label: string }[] = [
  { value: "today", label: "Today" },
  { value: "7d", label: "7 days" },
  { value: "month", label: "This month" },
  { value: "quarter", label: "Quarter" },
  { value: "custom", label: "Custom" },
];

/** Date range in the URL (`range`, `from`, `to`); "This month" is the default and is omitted. */
export function useUrlRange() {
  const url = useUrlState();
  const key = (url.get("range") as RangeKey) || "month";
  const from = url.get("from") ?? undefined;
  const to = url.get("to") ?? undefined;
  const range: DateRange = useMemo(() => ({ key, from, to }), [key, from, to]);
  return { range, url };
}

/** Today · 7 days · This month · Quarter · Custom, with a calendar for Custom (spec 8.1). */
export function RangeControl() {
  const { range, url } = useUrlRange();
  const [customOpen, setCustomOpen] = useState(false);
  return (
    <>
      <SegmentedControl
        label="Date range"
        options={RANGE_OPTIONS}
        value={range.key}
        onChange={(v) => {
          if (v === "custom") setCustomOpen(true);
          else url.set({ range: v === "month" ? null : v, from: null, to: null });
        }}
      />
      {(range.key === "custom" || customOpen) && (
        <DateRangePicker
          open={customOpen}
          onOpenChange={setCustomOpen}
          value={{ from: range.from, to: range.to }}
          onChange={(r) => url.set({ range: "custom", from: r.from?.slice(0, 10), to: r.to?.slice(0, 10) })}
        />
      )}
    </>
  );
}
