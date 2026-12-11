"use client";

import type { ColumnDef } from "@tanstack/react-table";
import { ArrowRight, Download, FileText, IndianRupee, Plus, Receipt } from "lucide-react";
import Link from "next/link";
import { useMemo } from "react";
import { getFinance, type FinanceData, type InvoiceRow, type PaymentRow } from "@/lib/api";
import { downloadCsv, toCsv } from "@/lib/csv";
import { formatCount, formatDate, formatDelta, formatIdentifier, formatINR, formatINRCompact, formatMonth } from "@/lib/format";
import { useQuery, useViewport } from "@/lib/hooks";
import { chartColors } from "@/lib/tokens";
import { cn, pluralize } from "@/lib/utils";
import { GroupedMonthlyChart } from "@/components/charts/lazy";
import { HBarList } from "@/components/charts/hbar-list";
import { useCreate } from "@/components/forms/create-provider";
import { InvoiceStatusBadge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardHeader } from "@/components/ui/card";
import { ChartCard, ChartSkeleton } from "@/components/ui/chart-card";
import { DataTable, MobileRowCard, TableSkeleton } from "@/components/ui/data-table";
import { KpiCard, KpiCardSkeleton } from "@/components/ui/kpi-card";
import { PageHeader } from "@/components/ui/page-header";
import { RangeControl, useUrlRange } from "@/components/ui/range-control";
import { SearchInput } from "@/components/ui/search-input";
import { Skeleton, SkeletonGroup } from "@/components/ui/skeleton";
import { EmptyState, ErrorState, FilteredEmpty } from "@/components/ui/states";
import { TabLinks } from "@/components/ui/tabs";
import { toast } from "@/components/ui/toast";
import { useInvoiceActions } from "./invoice-actions";
import { InvoiceDrawer } from "./invoice-drawer";

export type InvoiceTab = "all" | "draft" | "sent" | "overdue" | "paid";
const TABS: { value: InvoiceTab; label: string }[] = [
  { value: "all", label: "All" },
  { value: "draft", label: "Draft" },
  { value: "sent", label: "Sent" },
  { value: "overdue", label: "Overdue" },
  { value: "paid", label: "Paid" },
];
/** Sent = awaiting payment and not yet past due (includes part-paid). */
function inTab(inv: InvoiceRow, tab: InvoiceTab) {
  switch (tab) {
    case "draft":
      return inv.status === "Draft";
    case "sent":
      return (inv.status === "Sent" || inv.status === "Partially paid") && !inv.isOverdue;
    case "overdue":
      return inv.isOverdue;
    case "paid":
      return inv.status === "Paid";
    default:
      return true;
  }
}

export function FinanceView() {
  const { range, url } = useUrlRange();
  const q = useQuery(`finance:${JSON.stringify(range)}`, () => getFinance(range));
  const openCreate = useCreate();
  const invoiceId = url.get("invoice");

  return (
    <div className="mx-auto max-w-content">
      <PageHeader
        title="Finance"
        description="Invoices, payments and cash flow."
        actions={
          <>
            <RangeControl />
            <Button variant="secondary" onClick={() => openCreate("payment")} icon={<IndianRupee strokeWidth={1.5} aria-hidden="true" />}>
              Record payment
            </Button>
            <Button variant="primary" onClick={() => openCreate("invoice")} icon={<Plus strokeWidth={1.5} aria-hidden="true" />}>
              New invoice
            </Button>
          </>
        }
      />

      {q.status === "error" ? (
        <Card>
          <ErrorState thing="finance" module="finance" error={q.error} onRetry={q.retry} />
        </Card>
      ) : !q.data ? (
        <FinanceSkeleton visible={q.showSkeleton} />
      ) : (
        <FinanceBody data={q.data} />
      )}
      <InvoiceDrawer invoiceId={invoiceId} onClose={() => url.set({ invoice: null })} />
    </div>
  );
}

function FinanceSkeleton({ visible }: { visible: boolean }) {
  return (
    <SkeletonGroup visible={visible} label="Loading finance">
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {[0, 1, 2, 3].map((i) => (
          <KpiCardSkeleton key={i} />
        ))}
      </div>
      <div className="mt-4 grid grid-cols-1 gap-4 xl:grid-cols-12">
        <Card className="p-5 xl:col-span-8">
          <Skeleton className="mb-6 h-4 w-48" />
          <ChartSkeleton height={260} />
        </Card>
        <Card className="flex flex-col gap-6 p-5 xl:col-span-4">
          <Skeleton className="h-4 w-40" />
          {[0, 1, 2, 3].map((i) => (
            <Skeleton key={i} className="h-6 w-full" />
          ))}
        </Card>
      </div>
      <Card className="mt-4">
        <TableSkeleton rows={8} columns={8} />
      </Card>
    </SkeletonGroup>
  );
}

export function InvoiceNumberLink({ inv }: { inv: InvoiceRow }) {
  return (
    <Link href={`?invoice=${inv.id}`} scroll={false} onClick={(e) => e.stopPropagation()} className="whitespace-nowrap font-medium text-text-primary hover:text-primary-600 hover:underline">
      {formatIdentifier(inv.number)}
    </Link>
  );
}

function FinanceBody({ data: d }: { data: FinanceData }) {
  const { url } = useUrlRange();
  const openCreate = useCreate();
  const viewport = useViewport();
  const tab = (TABS.some((t) => t.value === url.get("tab")) ? url.get("tab") : "all") as InvoiceTab;
  const search = url.get("q") ?? "";
  const actions = useInvoiceActions({ onDuplicated: (inv) => url.set({ invoice: inv.id }) });
  const delta = (k: { value: number; previous: number }) => formatDelta(k.value, k.previous);

  const counts = useMemo(() => Object.fromEntries(TABS.map((t) => [t.value, d.invoices.filter((i) => inTab(i, t.value)).length])) as Record<InvoiceTab, number>, [d.invoices]);
  const rows = useMemo(() => {
    const s = search.trim().toLowerCase();
    return d.invoices.filter((i) => inTab(i, tab) && (!s || `${i.number} ${i.customerName} ${i.companyName ?? ""}`.toLowerCase().includes(s)));
  }, [d.invoices, tab, search]);
  const sum = (k: "total" | "paid" | "balance") => rows.reduce((a, r) => a + r[k], 0);

  const columns = useMemo<ColumnDef<InvoiceRow, unknown>[]>(
    () => [
      {
        id: "number",
        accessorFn: (i) => i.number,
        header: "Invoice #",
        meta: { label: "Invoice #", width: "w-40", required: true, footer: `${formatCount(rows.length)} ${pluralize(rows.length, "invoice")}` },
        cell: ({ row }) => <InvoiceNumberLink inv={row.original} />,
      },
      {
        id: "customer",
        accessorFn: (i) => i.customerName,
        header: "Customer",
        meta: { label: "Customer", width: "w-52" },
        cell: ({ row }) => (
          <span className="block min-w-0">
            <span className="block truncate text-text-primary" title={row.original.customerName}>
              {row.original.customerName}
            </span>
            {row.original.companyName && <span className="block truncate text-caption text-text-secondary">{row.original.companyName}</span>}
          </span>
        ),
      },
      { id: "issue", accessorFn: (i) => Date.parse(i.issueDate), header: "Issue date", meta: { label: "Issue date", width: "w-32" }, cell: ({ row }) => <span className="whitespace-nowrap tabular">{formatDate(row.original.issueDate)}</span> },
      {
        id: "due",
        accessorFn: (i) => Date.parse(i.dueDate),
        header: "Due date",
        meta: { label: "Due date", width: "w-32" },
        cell: ({ row }) => <span className={cn("whitespace-nowrap tabular", row.original.isOverdue && "font-medium text-danger-fg")}>{formatDate(row.original.dueDate)}</span>,
      },
      { id: "amount", accessorFn: (i) => i.total, header: "Amount", meta: { label: "Amount", align: "right", width: "w-32", footer: formatINR(sum("total")) }, cell: ({ row }) => formatINR(row.original.total) },
      { id: "paid", accessorFn: (i) => i.paid, header: "Paid", meta: { label: "Paid", align: "right", width: "w-32", footer: formatINR(sum("paid")) }, cell: ({ row }) => formatINR(row.original.paid) },
      {
        id: "balance",
        accessorFn: (i) => i.balance,
        header: "Balance",
        meta: { label: "Balance", align: "right", width: "w-32", footer: formatINR(sum("balance")) },
        cell: ({ row }) => <span className={cn(row.original.balance > 0 && "font-medium text-text-primary")}>{formatINR(row.original.balance)}</span>,
      },
      { id: "status", accessorFn: (i) => i.displayStatus, header: "Status", meta: { label: "Status", width: "w-32" }, cell: ({ row }) => <InvoiceStatusBadge status={row.original.isOverdue ? "Overdue" : row.original.displayStatus} /> },
    ],
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [rows],
  );

  const exportInvoices = () => {
    const csv = toCsv([
      ["Invoice", "Customer", "Company", "Issue date", "Due date", "Amount", "Paid", "Balance", "Status"],
      ...rows.map((i) => [i.number, i.customerName, i.companyName, formatDate(i.issueDate), formatDate(i.dueDate), i.total.toFixed(2), i.paid.toFixed(2), i.balance.toFixed(2), i.isOverdue ? "Overdue" : i.displayStatus]),
    ]);
    downloadCsv(`nexora-invoices-${new Date().toISOString().slice(0, 10)}.csv`, csv);
    toast.success(`Exported ${formatCount(rows.length)} ${pluralize(rows.length, "invoice")}`);
  };

  const noInvoices = d.invoices.length === 0;
  const ageingTotal = d.ageing.reduce((a, b) => a + b.amount, 0);

  return (
    <div className="flex flex-col gap-4">
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <KpiCard label="Revenue collected" value={formatINRCompact(d.revenue.value)} delta={delta(d.revenue)} deltaContext={d.rangeLabel} spark={d.revenue.spark} href="/finance/payments" />
        <KpiCard label="Expenses" value={formatINRCompact(d.expenses.value)} delta={delta(d.expenses)} positiveIsGood={false} deltaContext={d.rangeLabel} href="/finance/expenses" />
        <KpiCard label="Outstanding" value={formatINRCompact(d.outstanding.value)} delta={delta(d.outstanding)} positiveIsGood={false} deltaContext={d.rangeLabel} href="/finance?tab=sent" />
        <KpiCard
          label="Overdue"
          value={formatINRCompact(d.overdue.value)}
          delta={delta(d.overdue)}
          positiveIsGood={false}
          deltaContext={d.rangeLabel}
          subline={d.overdue.count ? `${formatCount(d.overdue.count)} ${pluralize(d.overdue.count, "invoice")}` : "Nothing overdue"}
          sublineTone={d.overdue.count ? "danger" : "secondary"}
          href="/finance?tab=overdue"
        />
      </div>

      <div className="grid grid-cols-1 gap-4 xl:grid-cols-12">
        <ChartCard
          className="xl:col-span-8"
          title="Revenue vs expenses"
          unit="₹ lakh"
          empty={d.monthly.every((m) => m.revenue === 0 && m.expenses === 0)}
          legend={[
            { label: "Revenue", color: chartColors.revenue },
            { label: "Expenses", color: chartColors.expenses },
          ]}
          summary={
            d.monthly.length
              ? `Revenue and expenses by month for the last 12 months. ${formatMonth(d.monthly[d.monthly.length - 1].month, true)}: revenue ${formatINR(d.monthly[d.monthly.length - 1].revenue)}, expenses ${formatINR(d.monthly[d.monthly.length - 1].expenses)}.`
              : "No data"
          }
          data={{
            columns: [{ label: "Month" }, { label: "Revenue", align: "right" }, { label: "Expenses", align: "right" }, { label: "Profit", align: "right" }],
            rows: d.monthly.map((m) => [formatMonth(m.month, true), formatINR(m.revenue), formatINR(m.expenses), formatINR(m.profit)]),
          }}
        >
          {d.monthly.every((m) => m.revenue === 0 && m.expenses === 0) ? (
            <EmptyState compact icon={Receipt} title="No revenue yet" description="Payments and expenses you record will appear here." />
          ) : (
            <GroupedMonthlyChart data={d.monthly} />
          )}
        </ChartCard>

        <ChartCard
          className="xl:col-span-4"
          title="Receivables ageing"
          empty={ageingTotal === 0}
          summary={`Unpaid balance by days past due: ${d.ageing.map((a) => `${a.bucket} ${formatINRCompact(a.amount)} across ${a.count} invoices`).join("; ")}.`}
          data={{
            columns: [{ label: "Days past due" }, { label: "Invoices", align: "right" }, { label: "Balance", align: "right" }],
            rows: d.ageing.map((a) => [a.bucket, formatCount(a.count), formatINR(a.amount)]),
          }}
          footer={
            ageingTotal > 0 ? (
              <span className="flex justify-between tabular">
                <span>Total outstanding</span>
                <span className="font-medium text-text-primary">{formatINRCompact(ageingTotal)}</span>
              </span>
            ) : undefined
          }
        >
          {ageingTotal === 0 ? (
            <EmptyState compact icon={Receipt} title="Nothing outstanding" description="Every sent invoice has been paid." />
          ) : (
            <div className="px-2 pt-2">
              <HBarList rows={d.ageing.map((a) => ({ key: a.bucket, label: a.bucket, value: a.amount, meta: `${formatCount(a.count)} · ${formatINRCompact(a.amount)}` }))} />
            </div>
          )}
        </ChartCard>
      </div>

      <Card aria-labelledby="invoices-title">
        <div className="flex flex-col gap-3 px-4 pt-4 sm:px-5 sm:pt-5">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <h2 id="invoices-title" className="text-h2 text-text-primary">
              Invoices
            </h2>
            <div className="flex w-full items-center gap-2 sm:w-auto">
              <SearchInput className="flex-1 sm:w-72" value={search} onSearch={(v) => url.set({ q: v || null })} placeholder="Search invoices" label="Search invoices" />
              <Button variant="secondary" onClick={exportInvoices} disabled={!rows.length} icon={<Download strokeWidth={1.5} aria-hidden="true" />}>
                <span className="max-sm:sr-only">Export</span>
              </Button>
            </div>
          </div>
          <TabLinks label="Invoice status" items={TABS.map((t) => ({ ...t, count: counts[t.value] }))} value={tab} onChange={(v) => url.set({ tab: v === "all" ? null : v })} />
        </div>
        {noInvoices ? (
          <EmptyState
            icon={FileText}
            title="No invoices yet"
            description="Create a GST invoice and send it on WhatsApp or email."
            action={
              <Button variant="primary" onClick={() => openCreate("invoice")} icon={<Plus strokeWidth={1.5} aria-hidden="true" />}>
                New invoice
              </Button>
            }
          />
        ) : (
          <DataTable
            data={rows}
            columns={columns}
            getRowId={(i) => i.id}
            caption={`Invoices — ${TABS.find((t) => t.value === tab)?.label}`}
            onRowClick={(i) => url.set({ invoice: i.id })}
            rowActions={actions.menuItems}
            rowActionsLabel={(i) => `Actions for ${i.number}`}
            initialSorting={[{ id: "issue", desc: true }]}
            showFooter={rows.length > 0}
            resetKey={`${tab}|${search}`}
            isMobile={viewport === "mobile"}
            maxHeightClass="max-h-[640px]"
            mobileCard={(i) => (
              <MobileRowCard
                onClick={() => url.set({ invoice: i.id })}
                primary={formatIdentifier(i.number)}
                secondary={`${i.customerName} · Due ${formatDate(i.dueDate)}`}
                value={
                  <span className="flex flex-col items-end gap-1">
                    <span className="font-medium text-text-primary">{formatINR(i.balance > 0 ? i.balance : i.total)}</span>
                    <InvoiceStatusBadge status={i.isOverdue ? "Overdue" : i.displayStatus} />
                  </span>
                }
              />
            )}
            empty={
              search ? (
                <FilteredEmpty query={search} onClear={() => url.set({ q: null })} />
              ) : (
                <EmptyState compact icon={FileText} title={`No ${TABS.find((t) => t.value === tab)?.label.toLowerCase()} invoices`} description={tab === "overdue" ? "Nothing is past due. Nice work." : "Invoices with this status will appear here."} />
              )
            }
          />
        )}
      </Card>

      <PaymentHistory payments={d.payments} />
      {actions.dialogs}
    </div>
  );
}

function PaymentHistory({ payments }: { payments: PaymentRow[] }) {
  const viewport = useViewport();
  const recent = payments.slice(0, 50);
  const columns = usePaymentColumns(recent);
  return (
    <Card>
      <CardHeader
        title="Payment history"
        description="Latest 50 payments"
        actions={
          <Button variant="link" size="sm" asChild>
            <Link href="/finance/payments">
              View all <ArrowRight className="size-4" strokeWidth={1.5} aria-hidden="true" />
            </Link>
          </Button>
        }
      />
      {recent.length === 0 ? (
        <EmptyState compact icon={IndianRupee} title="No payments yet" description="Payments you record against invoices will appear here." />
      ) : (
        <DataTable
          data={recent}
          columns={columns}
          getRowId={(p) => p.id}
          caption="Payment history"
          initialPageSize={10}
          pageSizeOptions={[10, 25, 50]}
          initialSorting={[{ id: "date", desc: true }]}
          showFooter
          isMobile={viewport === "mobile"}
          maxHeightClass="max-h-[560px]"
          mobileCard={(p) => <PaymentMobileCard p={p} />}
        />
      )}
    </Card>
  );
}

export function PaymentMobileCard({ p }: { p: PaymentRow }) {
  return <MobileRowCard href={`/finance?invoice=${p.invoiceId}`} primary={p.customerName} secondary={`${formatDate(p.date)} · ${p.method} · ${formatIdentifier(p.invoiceNumber)}`} value={<span className="font-medium text-text-primary">{formatINR(p.amount)}</span>} />;
}

export function usePaymentColumns(rows: PaymentRow[]) {
  return useMemo<ColumnDef<PaymentRow, unknown>[]>(
    () => [
      { id: "date", accessorFn: (p) => Date.parse(p.date), header: "Date", meta: { label: "Date", width: "w-32", footer: `${formatCount(rows.length)} ${pluralize(rows.length, "payment")}` }, cell: ({ row }) => <span className="whitespace-nowrap tabular">{formatDate(row.original.date)}</span> },
      {
        id: "customer",
        accessorFn: (p) => p.customerName,
        header: "Customer",
        meta: { label: "Customer", width: "w-52" },
        cell: ({ row }) => (
          <Link href={`/contacts/${row.original.contactId}`} className="block truncate text-text-primary hover:text-primary-600 hover:underline" title={row.original.customerName}>
            {row.original.customerName}
          </Link>
        ),
      },
      {
        id: "invoice",
        accessorFn: (p) => p.invoiceNumber,
        header: "Invoice",
        meta: { label: "Invoice", width: "w-40" },
        cell: ({ row }) => (
          <Link href={`/finance?invoice=${row.original.invoiceId}`} className="whitespace-nowrap text-text-primary hover:text-primary-600 hover:underline">
            {formatIdentifier(row.original.invoiceNumber)}
          </Link>
        ),
      },
      { id: "method", accessorFn: (p) => p.method, header: "Method", meta: { label: "Method", width: "w-32" } },
      { id: "reference", accessorFn: (p) => p.reference, header: "Reference", enableSorting: false, meta: { label: "Reference", width: "w-40" }, cell: ({ row }) => <span className="block truncate tabular">{row.original.reference || "—"}</span> },
      { id: "amount", accessorFn: (p) => p.amount, header: "Amount", meta: { label: "Amount", align: "right", width: "w-32", footer: formatINR(rows.reduce((a, p) => a + p.amount, 0)) }, cell: ({ row }) => formatINR(row.original.amount) },
    ],
    [rows],
  );
}
