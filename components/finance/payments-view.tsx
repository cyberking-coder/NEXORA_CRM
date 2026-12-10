"use client";

import { Download, IndianRupee } from "lucide-react";
import { useMemo } from "react";
import { getFinance, resolveRange } from "@/lib/api";
import { downloadCsv, toCsv } from "@/lib/csv";
import { formatCount, formatDate, formatINR, formatINRCompact } from "@/lib/format";
import { useQuery, useViewport } from "@/lib/hooks";
import { PAYMENT_METHODS, type PaymentMethod } from "@/lib/types";
import { pluralize } from "@/lib/utils";
import { useCreate } from "@/components/forms/create-provider";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { DataTable, TableSkeleton } from "@/components/ui/data-table";
import { PageHeader } from "@/components/ui/page-header";
import { RangeControl, useUrlRange } from "@/components/ui/range-control";
import { SearchInput } from "@/components/ui/search-input";
import { Select } from "@/components/ui/select";
import { SkeletonGroup } from "@/components/ui/skeleton";
import { EmptyState, ErrorState, FilteredEmpty } from "@/components/ui/states";
import { toast } from "@/components/ui/toast";
import { PaymentMobileCard, usePaymentColumns } from "./finance-view";

/** All payments received in the selected period, with method filter and CSV export. */
export function PaymentsView() {
  const { range, url } = useUrlRange();
  const q = useQuery(`finance:${JSON.stringify(range)}`, () => getFinance(range));
  const openCreate = useCreate();
  const viewport = useViewport();
  const search = url.get("q") ?? "";
  const method = (url.get("method") as PaymentMethod | null) ?? null;
  const r = resolveRange(range);

  const rows = useMemo(() => {
    const s = search.trim().toLowerCase();
    return (q.data?.payments ?? []).filter((p) => {
      const t = Date.parse(p.date);
      if (t < r.start || t > r.end) return false;
      if (method && p.method !== method) return false;
      return !s || `${p.customerName} ${p.invoiceNumber} ${p.reference}`.toLowerCase().includes(s);
    });
  }, [q.data, search, method, r.start, r.end]);
  const columns = usePaymentColumns(rows);
  const total = rows.reduce((a, p) => a + p.amount, 0);

  const exportRows = () => {
    downloadCsv(
      `nexora-payments-${new Date().toISOString().slice(0, 10)}.csv`,
      toCsv([["Date", "Customer", "Invoice", "Method", "Reference", "Amount"], ...rows.map((p) => [formatDate(p.date), p.customerName, p.invoiceNumber, p.method, p.reference, p.amount.toFixed(2)])]),
    );
    toast.success(`Exported ${formatCount(rows.length)} ${pluralize(rows.length, "payment")}`);
  };

  return (
    <div className="mx-auto max-w-content">
      <PageHeader
        breadcrumb={[{ label: "Finance", href: "/finance" }, { label: "Payments" }]}
        title="Payments"
        description={q.data ? `${formatCount(rows.length)} ${pluralize(rows.length, "payment")} · ${formatINRCompact(total)} received` : "Payments received against invoices."}
        actions={
          <>
            <RangeControl />
            <Button variant="primary" onClick={() => openCreate("payment")} icon={<IndianRupee strokeWidth={1.5} aria-hidden="true" />}>
              Record payment
            </Button>
          </>
        }
      />
      <Card>
        <div className="flex flex-wrap items-center gap-2 p-4 sm:px-5">
          <SearchInput className="w-full sm:w-80" value={search} onSearch={(v) => url.set({ q: v || null })} placeholder="Search payments" label="Search payments" />
          <Select<PaymentMethod | "all">
            label="Payment method"
            className="w-44"
            value={method ?? "all"}
            onChange={(v) => url.set({ method: v === "all" ? null : v })}
            options={[{ value: "all", label: "All methods" }, ...PAYMENT_METHODS.map((m) => ({ value: m, label: m }))]}
          />
          <Button variant="secondary" className="ml-auto" onClick={exportRows} disabled={!rows.length} icon={<Download strokeWidth={1.5} aria-hidden="true" />}>
            Export
          </Button>
        </div>
        {q.status === "error" ? (
          <ErrorState thing="payments" module="finance" error={q.error} onRetry={q.retry} />
        ) : !q.data ? (
          <SkeletonGroup visible={q.showSkeleton} label="Loading payments">
            <TableSkeleton rows={10} columns={6} />
          </SkeletonGroup>
        ) : q.data.payments.length === 0 ? (
          <EmptyState icon={IndianRupee} title="No payments yet" description="Record a payment against an invoice and it will appear here." action={<Button variant="primary" onClick={() => openCreate("payment")}>Record payment</Button>} />
        ) : (
          <DataTable
            data={rows}
            columns={columns}
            getRowId={(p) => p.id}
            caption="Payments"
            initialSorting={[{ id: "date", desc: true }]}
            showFooter={rows.length > 0}
            resetKey={`${search}|${method}|${r.start}`}
            isMobile={viewport === "mobile"}
            mobileCard={(p) => <PaymentMobileCard p={p} />}
            empty={
              search || method ? (
                <FilteredEmpty query={search || undefined} onClear={() => url.set({ q: null, method: null })} />
              ) : (
                <EmptyState compact icon={IndianRupee} title="No payments in this period" description="Try a longer date range." />
              )
            }
          />
        )}
      </Card>
    </div>
  );
}
