"use client";

import { ChevronLeft, ChevronRight } from "lucide-react";
import { formatRange } from "@/lib/format";
import { Button } from "./button";
import { Select } from "./select";

/** Pagination footer (spec 7): rows per page 25/50/100, "1–25 of 1,240", prev/next. */
export function Pagination({
  pageIndex,
  pageSize,
  total,
  pageSizeOptions = [25, 50, 100],
  onPageChange,
  onPageSizeChange,
}: {
  pageIndex: number;
  pageSize: number;
  total: number;
  pageSizeOptions?: number[];
  onPageChange: (index: number) => void;
  onPageSizeChange: (size: number) => void;
}) {
  const start = total === 0 ? 0 : pageIndex * pageSize + 1;
  const end = Math.min(total, (pageIndex + 1) * pageSize);
  const pageCount = Math.max(1, Math.ceil(total / pageSize));
  return (
    <nav aria-label="Pagination" className="flex flex-wrap items-center justify-between gap-3 border-t border-border px-4 py-3">
      <div className="flex items-center gap-2 text-body-sm text-text-secondary">
        <span id="rows-per-page" className="hidden sm:inline">
          Rows per page
        </span>
        <Select<string>
          size="sm"
          label="Rows per page"
          className="w-20"
          value={String(pageSize)}
          onChange={(v) => onPageSizeChange(Number(v))}
          options={pageSizeOptions.map((n) => ({ value: String(n), label: String(n) }))}
        />
      </div>
      <div className="flex items-center gap-3">
        <span className="text-body-sm text-text-secondary tabular" aria-live="polite">
          {formatRange(start, end, total)}
        </span>
        <div className="flex items-center gap-1">
          <Button variant="secondary" size="icon-sm" className="coarse:size-11" aria-label="Previous page" disabled={pageIndex === 0} onClick={() => onPageChange(pageIndex - 1)}>
            <ChevronLeft strokeWidth={1.5} aria-hidden="true" />
          </Button>
          <Button variant="secondary" size="icon-sm" className="coarse:size-11" aria-label="Next page" disabled={pageIndex >= pageCount - 1} onClick={() => onPageChange(pageIndex + 1)}>
            <ChevronRight strokeWidth={1.5} aria-hidden="true" />
          </Button>
        </div>
      </div>
    </nav>
  );
}
