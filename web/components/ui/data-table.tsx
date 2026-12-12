"use client";

import {
  flexRender,
  getCoreRowModel,
  getPaginationRowModel,
  getSortedRowModel,
  useReactTable,
  type ColumnDef,
  type ColumnOrderState,
  type Row,
  type RowData,
  type RowSelectionState,
  type SortingState,
  type VisibilityState,
} from "@tanstack/react-table";
import { ArrowDown, ArrowUp, ArrowUpDown, Ellipsis } from "lucide-react";
import Link from "next/link";
import { useEffect, useMemo, useState, type ReactNode } from "react";
import { cn } from "@/lib/utils";
import { Button } from "./button";
import { Checkbox } from "./checkbox";
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from "./dropdown-menu";
import { Pagination } from "./pagination";
import { Skeleton } from "./skeleton";

declare module "@tanstack/react-table" {
  // eslint-disable-next-line @typescript-eslint/no-unused-vars
  interface ColumnMeta<TData extends RowData, TValue> {
    /** Numbers are right-aligned (spec 7). */
    align?: "left" | "right";
    /** Label used in column settings and the mobile card. */
    label?: string;
    /** Width class for <col>. */
    width?: string;
    /** Footer cell content (totals row in <tfoot>). */
    footer?: ReactNode;
    cellClassName?: string;
    /** Can't be hidden in column settings. */
    required?: boolean;
  }
}

export type Density = "comfortable" | "compact";

/**
 * Server mode (D-023): the caller fetches one page at a time. The table shows `data` as the
 * current page, reports page, page-size and sort changes, and leaves filtering, sorting and
 * counting to the server. Selection covers the rows on the current page.
 */
export interface DataTableServer {
  total: number;
  pageIndex: number;
  pageSize: number;
  sorting: SortingState;
  onPageChange: (pageIndex: number) => void;
  onPageSizeChange: (pageSize: number) => void;
  onSortingChange: (sorting: SortingState) => void;
  /** A new page is loading: the current rows stay visible but are marked busy. */
  loading?: boolean;
}

export interface DataTableProps<T> {
  data: T[];
  columns: ColumnDef<T, unknown>[];
  getRowId: (row: T) => string;
  /** Accessible table name. */
  caption: string;
  onRowClick?: (row: T) => void;
  selectable?: boolean;
  /** Bulk-action bar replaces the toolbar when rows are selected. */
  bulkActions?: (rows: T[], clear: () => void) => ReactNode;
  toolbar?: ReactNode;
  rowActions?: (row: T) => ReactNode;
  rowActionsLabel?: (row: T) => string;
  density?: Density;
  columnVisibility?: VisibilityState;
  columnOrder?: ColumnOrderState;
  pageSizeOptions?: number[];
  initialPageSize?: number;
  initialSorting?: SortingState;
  showFooter?: boolean;
  /** Rendered instead of the table below 640px (spec 10: tables become card lists). */
  mobileCard?: (row: T) => ReactNode;
  isMobile?: boolean;
  empty?: ReactNode;
  /** Reset page and selection when this key changes (e.g. filters). */
  resetKey?: string;
  paginate?: boolean;
  className?: string;
  maxHeightClass?: string;
  /** Fetch pages from the server instead of paging and sorting `data` here. */
  server?: DataTableServer;
}

export function DataTable<T>({
  data,
  columns,
  getRowId,
  caption,
  onRowClick,
  selectable,
  bulkActions,
  toolbar,
  rowActions,
  rowActionsLabel,
  density = "comfortable",
  columnVisibility,
  columnOrder,
  pageSizeOptions = [25, 50, 100],
  initialPageSize = 25,
  initialSorting = [],
  showFooter,
  mobileCard,
  isMobile,
  empty,
  resetKey,
  paginate = true,
  className,
  maxHeightClass = "max-h-[calc(100dvh-280px)]",
  server,
}: DataTableProps<T>) {
  const [localSorting, setLocalSorting] = useState<SortingState>(initialSorting);
  const [rowSelection, setRowSelection] = useState<RowSelectionState>({});
  const [localPagination, setLocalPagination] = useState({ pageIndex: 0, pageSize: initialPageSize });
  const sorting = server ? server.sorting : localSorting;
  const pagination = server ? { pageIndex: server.pageIndex, pageSize: server.pageSize } : localPagination;
  const setPageIndex = (i: number) => (server ? server.onPageChange(i) : setLocalPagination((p) => ({ ...p, pageIndex: i })));
  const setPageSize = (size: number) => (server ? server.onPageSizeChange(size) : setLocalPagination({ pageIndex: 0, pageSize: size }));

  useEffect(() => {
    setLocalPagination((p) => ({ ...p, pageIndex: 0 }));
    setRowSelection({});
  }, [resetKey]);

  // In server mode the selection belongs to the page on screen.
  const serverPage = server ? `${server.pageIndex}:${server.pageSize}:${JSON.stringify(server.sorting)}` : "";
  useEffect(() => {
    if (serverPage) setRowSelection({});
  }, [serverPage]);

  const allColumns = useMemo<ColumnDef<T, unknown>[]>(() => {
    const cols: ColumnDef<T, unknown>[] = [];
    if (selectable) {
      cols.push({
        id: "__select",
        enableSorting: false,
        meta: { width: "w-10", required: true },
        header: ({ table }) => (
          <Checkbox
            aria-label={table.getIsAllPageRowsSelected() ? "Deselect all rows on this page" : "Select all rows on this page"}
            checked={table.getIsAllPageRowsSelected() ? true : table.getIsSomePageRowsSelected() ? "indeterminate" : false}
            onCheckedChange={(v) => table.toggleAllPageRowsSelected(!!v)}
          />
        ),
        cell: ({ row }) => (
          <Checkbox
            aria-label="Select row"
            checked={row.getIsSelected()}
            onCheckedChange={(v) => row.toggleSelected(!!v)}
            onClick={(e) => e.stopPropagation()}
          />
        ),
      });
    }
    cols.push(...columns);
    if (rowActions) {
      cols.push({
        id: "__actions",
        enableSorting: false,
        meta: { width: "w-12", align: "right", required: true },
        header: () => <span className="sr-only">Actions</span>,
        cell: ({ row }) => (
          <div onClick={(e) => e.stopPropagation()} onKeyDown={(e) => e.stopPropagation()}>
            <DropdownMenu>
              <DropdownMenuTrigger asChild>
                <Button variant="ghost" size="icon-sm" aria-label={rowActionsLabel ? rowActionsLabel(row.original) : "Row actions"} className="coarse:size-11">
                  <Ellipsis strokeWidth={1.5} aria-hidden="true" />
                </Button>
              </DropdownMenuTrigger>
              <DropdownMenuContent>{rowActions(row.original)}</DropdownMenuContent>
            </DropdownMenu>
          </div>
        ),
      });
    }
    return cols;
  }, [columns, selectable, rowActions, rowActionsLabel]);

  const order = useMemo(() => (columnOrder ? ["__select", ...columnOrder, "__actions"] : undefined), [columnOrder]);

  const table = useReactTable({
    data,
    columns: allColumns,
    getRowId: (row) => getRowId(row),
    state: { sorting, rowSelection, pagination, columnVisibility: columnVisibility ?? {}, ...(order ? { columnOrder: order } : {}) },
    onSortingChange: (updater) => {
      const next = typeof updater === "function" ? updater(sorting) : updater;
      if (server) server.onSortingChange(next);
      else setLocalSorting(next);
    },
    onRowSelectionChange: setRowSelection,
    onPaginationChange: (updater) => {
      const next = typeof updater === "function" ? updater(pagination) : updater;
      if (next.pageSize !== pagination.pageSize) setPageSize(next.pageSize);
      else setPageIndex(next.pageIndex);
    },
    getCoreRowModel: getCoreRowModel(),
    getSortedRowModel: server ? undefined : getSortedRowModel(),
    getPaginationRowModel: paginate && !server ? getPaginationRowModel() : undefined,
    manualSorting: !!server,
    manualPagination: !!server,
    pageCount: server ? Math.max(1, Math.ceil(server.total / server.pageSize)) : undefined,
    enableRowSelection: !!selectable,
    autoResetPageIndex: false,
  });

  const selected = table.getSelectedRowModel().rows.map((r) => r.original);
  const clear = () => setRowSelection({});
  const rows = table.getRowModel().rows;
  const total = server ? server.total : table.getPrePaginationRowModel().rows.length;
  const rowHeight = density === "compact" ? "h-10" : "h-12";
  const visibleCols = table.getVisibleLeafColumns();
  // First data column (after the checkbox) is sticky on horizontal scroll.
  const stickyId = visibleCols.find((c) => c.id !== "__select")?.id;

  const toolbarNode =
    selectable && selected.length > 0 && bulkActions ? (
      <div className="flex min-h-14 flex-wrap items-center gap-2 border-b border-border bg-primary-50 px-4 py-2" role="region" aria-label="Bulk actions">
        <span className="mr-2 text-body font-medium text-primary-800" aria-live="polite">
          {selected.length} selected
        </span>
        {bulkActions(selected, clear)}
        <Button variant="ghost" size="sm" onClick={clear} className="ml-auto">
          Clear
        </Button>
      </div>
    ) : toolbar ? (
      <div className="border-b border-border px-4 py-3">{toolbar}</div>
    ) : null;

  const pager =
    paginate && total > 0 ? (
      <Pagination
        pageIndex={pagination.pageIndex}
        pageSize={pagination.pageSize}
        total={total}
        pageSizeOptions={pageSizeOptions}
        onPageChange={setPageIndex}
        onPageSizeChange={setPageSize}
      />
    ) : null;

  if (isMobile && mobileCard) {
    return (
      <div className={cn("min-w-0", className)}>
        {toolbarNode}
        {total === 0 ? (
          empty
        ) : (
          <ul className={cn("divide-y divide-divider", server?.loading && "opacity-60")} aria-label={caption} aria-busy={server?.loading || undefined}>
            {rows.map((row) => (
              <li key={row.id}>{mobileCard(row.original)}</li>
            ))}
          </ul>
        )}
        {pager}
      </div>
    );
  }

  return (
    <div className={cn("min-w-0", className)}>
      {toolbarNode}
      {total === 0 ? (
        empty
      ) : (
        <div className={cn("relative overflow-auto scrollbar-thin", maxHeightClass, server?.loading && "opacity-60 transition-opacity duration-fast")} aria-busy={server?.loading || undefined}>
          <table className="w-full border-separate border-spacing-0 text-body-sm">
            <caption className="sr-only">{caption}</caption>
            <colgroup>
              {visibleCols.map((c) => (
                <col key={c.id} className={c.columnDef.meta?.width} />
              ))}
            </colgroup>
            <thead className="sticky top-0 z-20">
              {table.getHeaderGroups().map((hg) => (
                <tr key={hg.id}>
                  {hg.headers.map((header) => {
                    const meta = header.column.columnDef.meta;
                    const sortable = header.column.getCanSort();
                    const sorted = header.column.getIsSorted();
                    const right = meta?.align === "right";
                    const sticky = header.column.id === "__select" || header.column.id === stickyId;
                    return (
                      <th
                        key={header.id}
                        scope="col"
                        aria-sort={sortable ? (sorted === "asc" ? "ascending" : sorted === "desc" ? "descending" : "none") : undefined}
                        className={cn(
                          "h-10 whitespace-nowrap border-b border-border bg-surface px-3 text-caption font-medium text-text-secondary",
                          right ? "text-right" : "text-left",
                          header.column.id === "__select" && "w-10 pl-4 pr-0",
                          sticky && "sticky z-10",
                          header.column.id === "__select" && "left-0",
                          header.column.id === stickyId && (selectable ? "left-10" : "left-0"),
                        )}
                      >
                        {header.isPlaceholder ? null : sortable ? (
                          <button
                            type="button"
                            onClick={header.column.getToggleSortingHandler()}
                            className={cn("-mx-1 inline-flex h-8 items-center gap-1 rounded-sm px-1 hover:text-text-primary", right && "flex-row-reverse", sorted && "text-text-primary")}
                          >
                            {flexRender(header.column.columnDef.header, header.getContext())}
                            {sorted === "asc" ? (
                              <ArrowUp className="size-4" strokeWidth={1.5} aria-hidden="true" />
                            ) : sorted === "desc" ? (
                              <ArrowDown className="size-4" strokeWidth={1.5} aria-hidden="true" />
                            ) : (
                              <ArrowUpDown className="size-4 text-text-disabled" strokeWidth={1.5} aria-hidden="true" />
                            )}
                          </button>
                        ) : (
                          flexRender(header.column.columnDef.header, header.getContext())
                        )}
                      </th>
                    );
                  })}
                </tr>
              ))}
            </thead>
            <tbody>
              {rows.map((row) => (
                <TableRow key={row.id} row={row} rowHeight={rowHeight} onRowClick={onRowClick} stickyId={stickyId} selectable={!!selectable} />
              ))}
            </tbody>
            {showFooter && (
              <tfoot className="sticky bottom-0 z-20">
                <tr>
                  {visibleCols.map((c) => {
                    const meta = c.columnDef.meta;
                    const sticky = c.id === "__select" || c.id === stickyId;
                    return (
                      <td
                        key={c.id}
                        className={cn(
                          "h-12 whitespace-nowrap border-t border-border bg-subtle px-3 text-body-sm font-semibold text-text-primary tabular",
                          meta?.align === "right" ? "text-right" : "text-left",
                          sticky && "sticky z-10",
                          c.id === "__select" && "left-0",
                          c.id === stickyId && (selectable ? "left-10" : "left-0"),
                        )}
                      >
                        {meta?.footer}
                      </td>
                    );
                  })}
                </tr>
              </tfoot>
            )}
          </table>
        </div>
      )}
      {pager}
    </div>
  );
}

function TableRow<T>({ row, rowHeight, onRowClick, stickyId, selectable }: { row: Row<T>; rowHeight: string; onRowClick?: (row: T) => void; stickyId?: string; selectable: boolean }) {
  const selected = row.getIsSelected();
  return (
    <tr
      onClick={onRowClick ? () => onRowClick(row.original) : undefined}
      className={cn("group", onRowClick && "cursor-pointer")}
      aria-selected={selectable ? selected : undefined}
    >
      {row.getVisibleCells().map((cell) => {
        const meta = cell.column.columnDef.meta;
        const sticky = cell.column.id === "__select" || cell.column.id === stickyId;
        return (
          <td
            key={cell.id}
            className={cn(
              rowHeight,
              "border-b border-divider px-3 align-middle text-body-sm text-text-primary transition-colors duration-fast",
              selected ? "bg-primary-50" : "bg-surface group-hover:bg-subtle",
              meta?.align === "right" ? "text-right tabular" : "text-left",
              cell.column.id === "__select" && "w-10 pl-4 pr-0",
              sticky && "sticky z-10",
              cell.column.id === "__select" && "left-0",
              cell.column.id === stickyId && (selectable ? "left-10" : "left-0"),
              meta?.cellClassName,
            )}
          >
            {flexRender(cell.column.columnDef.cell, cell.getContext())}
          </td>
        );
      })}
    </tr>
  );
}

export function TableSkeleton({ rows = 8, columns = 6, selectable }: { rows?: number; columns?: number; selectable?: boolean }) {
  return (
    <div className="w-full">
      <div className="flex h-10 items-center gap-6 border-b border-border px-4">
        {Array.from({ length: columns }, (_, i) => (
          <Skeleton key={i} className="h-3 flex-1" />
        ))}
      </div>
      {Array.from({ length: rows }, (_, r) => (
        <div key={r} className="flex h-12 items-center gap-6 border-b border-divider px-4">
          {selectable && <Skeleton className="size-4 shrink-0 rounded-sm" />}
          {Array.from({ length: columns }, (_, c) => (
            <Skeleton key={c} className={cn("h-3 flex-1", c === 0 && "flex-[1.6]")} />
          ))}
        </div>
      ))}
    </div>
  );
}

/** Mobile card row (spec 10): primary line, secondary line, right-aligned key value. */
export function MobileRowCard({ href, onClick, primary, secondary, value, leading }: { href?: string; onClick?: () => void; primary: ReactNode; secondary?: ReactNode; value?: ReactNode; leading?: ReactNode }) {
  const content = (
    <>
      {leading}
      <span className="min-w-0 flex-1">
        <span className="block truncate text-body font-medium text-text-primary">{primary}</span>
        {secondary && <span className="mt-0.5 block truncate text-body-sm text-text-secondary">{secondary}</span>}
      </span>
      {value && <span className="shrink-0 text-right text-body-sm tabular">{value}</span>}
    </>
  );
  const cls = "flex min-h-16 w-full items-center gap-3 px-4 py-3 text-left hover:bg-subtle";
  if (href)
    return (
      <Link href={href} className={cls}>
        {content}
      </Link>
    );
  return (
    <button type="button" onClick={onClick} className={cls}>
      {content}
    </button>
  );
}
