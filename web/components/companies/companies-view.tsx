"use client";

import type { ColumnDef, SortingState } from "@tanstack/react-table";
import { Building2, X } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useMemo, useState } from "react";
import { queryCompanies, type CompanyRow } from "@/lib/api";
import { formatCount, formatIdentifier, formatINR, formatINRCompact } from "@/lib/format";
import { useQuery, useUrlState, useViewport } from "@/lib/hooks";
import { pluralize } from "@/lib/utils";
import { CompanyMark } from "@/components/ui/avatar";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { DataTable, MobileRowCard, TableSkeleton } from "@/components/ui/data-table";
import { PageHeader } from "@/components/ui/page-header";
import { SearchInput } from "@/components/ui/search-input";
import { SkeletonGroup } from "@/components/ui/skeleton";
import { EmptyState, ErrorState, FilteredEmpty } from "@/components/ui/states";

/** Companies: every account with its contacts, open pipeline and outstanding balance. */
export function CompaniesView() {
  const url = useUrlState();
  const router = useRouter();
  const viewport = useViewport();
  const search = url.get("q") ?? "";
  const highlight = url.get("highlight");

  // The server filters, sorts and pages (D-023).
  const [paging, setPaging] = useState({ pageIndex: 0, pageSize: 25 });
  const [sorting, setSorting] = useState<SortingState>([]);
  useEffect(() => setPaging((p) => ({ ...p, pageIndex: 0 })), [search, highlight]);
  const companyQuery = { q: search, highlight, page: paging.pageIndex, pageSize: paging.pageSize, sort: sorting[0] ?? null };
  const q = useQuery(`companies:${JSON.stringify(companyQuery)}`, () => queryCompanies(companyQuery), { keepPrevious: true });
  const filtered = !!(search.trim() || highlight);
  // The header counts every company, so it keeps the last unfiltered total.
  const [allCount, setAllCount] = useState<number | null>(null);
  useEffect(() => {
    if (q.data && !filtered) setAllCount(q.data.total);
  }, [q.data, filtered]);
  const focused = highlight ? q.data?.rows.find((c) => c.id === highlight) : undefined;

  const columns = useMemo<ColumnDef<CompanyRow, unknown>[]>(
    () => [
      {
        id: "name",
        accessorFn: (c) => c.name,
        header: "Company",
        meta: { label: "Company", width: "w-60" },
        cell: ({ row }) => (
          <Link href={`/contacts?company=${row.original.id}`} onClick={(e) => e.stopPropagation()} className="flex min-w-0 items-center gap-3" title={row.original.name}>
            <CompanyMark name={row.original.name} className="size-8 text-caption" />
            <span className="truncate font-medium text-text-primary">{row.original.name}</span>
          </Link>
        ),
      },
      { id: "industry", accessorFn: (c) => c.industry, header: "Industry", meta: { label: "Industry", width: "w-40" } },
      { id: "city", accessorFn: (c) => c.city, header: "City", meta: { label: "City", width: "w-32" } },
      { id: "gstin", accessorFn: (c) => c.gstin, header: "GSTIN", enableSorting: false, meta: { label: "GSTIN", width: "w-44" }, cell: ({ row }) => <span className="whitespace-nowrap tabular">{formatIdentifier(row.original.gstin)}</span> },
      { id: "contacts", accessorFn: (c) => c.contacts, header: "Contacts", meta: { label: "Contacts", align: "right", width: "w-28" }, cell: ({ row }) => formatCount(row.original.contacts) },
      { id: "deals", accessorFn: (c) => c.openDeals, header: "Open deals", meta: { label: "Open deals", align: "right", width: "w-28" }, cell: ({ row }) => formatCount(row.original.openDeals) },
      { id: "pipeline", accessorFn: (c) => c.pipelineValue, header: "Pipeline", meta: { label: "Pipeline", align: "right", width: "w-32" }, cell: ({ row }) => formatINR(row.original.pipelineValue) },
      { id: "outstanding", accessorFn: (c) => c.outstanding, header: "Outstanding", meta: { label: "Outstanding", align: "right", width: "w-32" }, cell: ({ row }) => formatINR(row.original.outstanding) },
    ],
    [],
  );

  return (
    <div className="mx-auto max-w-content">
      <PageHeader title="Companies" description={allCount !== null ? `${formatCount(allCount)} ${pluralize(allCount, "company", "companies")}` : "Accounts your contacts belong to."} />
      <Card>
        <div className="flex flex-wrap items-center gap-2 p-4 sm:px-5">
          <SearchInput className="w-full sm:w-80" value={search} onSearch={(v) => url.set({ q: v || null })} placeholder="Search companies" label="Search companies" />
          {focused && (
            <span className="inline-flex h-8 items-center gap-1 rounded-full border border-primary-200 bg-primary-50 pl-3 pr-1 text-body-sm text-primary-700">
              Showing {focused.name}
              <Button variant="ghost" size="icon-sm" className="size-6 rounded-full" aria-label="Show all companies" onClick={() => url.set({ highlight: null })}>
                <X strokeWidth={1.5} aria-hidden="true" />
              </Button>
            </span>
          )}
        </div>
        {q.status === "error" ? (
          <ErrorState thing="companies" module="companies" error={q.error} onRetry={q.retry} />
        ) : !q.data ? (
          <SkeletonGroup visible={q.showSkeleton} label="Loading companies">
            <TableSkeleton rows={10} columns={6} />
          </SkeletonGroup>
        ) : q.data.total === 0 && !filtered ? (
          <EmptyState icon={Building2} title="No companies yet" description="Companies are added when you create a contact with a company name." />
        ) : (
          <DataTable
            data={q.data.rows}
            columns={columns}
            getRowId={(c) => c.id}
            caption="Companies"
            onRowClick={(c) => router.push(`/contacts?company=${c.id}`)}
            resetKey={`${search}|${highlight}`}
            server={{
              total: q.data.total,
              pageIndex: paging.pageIndex,
              pageSize: paging.pageSize,
              sorting,
              loading: q.fetching,
              onPageChange: (pageIndex) => setPaging((p) => ({ ...p, pageIndex })),
              onPageSizeChange: (pageSize) => setPaging({ pageIndex: 0, pageSize }),
              onSortingChange: (next) => {
                setSorting(next);
                setPaging((p) => ({ ...p, pageIndex: 0 }));
              },
            }}
            isMobile={viewport === "mobile"}
            mobileCard={(c) => (
              <MobileRowCard
                href={`/contacts?company=${c.id}`}
                leading={<CompanyMark name={c.name} />}
                primary={c.name}
                secondary={`${c.industry} · ${c.city} · ${formatCount(c.contacts)} ${pluralize(c.contacts, "contact")}`}
                value={c.pipelineValue ? <span className="text-text-primary">{formatINRCompact(c.pipelineValue)}</span> : undefined}
              />
            )}
            empty={<FilteredEmpty query={search || undefined} onClear={() => url.set({ q: null, highlight: null })} />}
          />
        )}
      </Card>
    </div>
  );
}
