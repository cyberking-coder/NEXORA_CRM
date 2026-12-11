"use client";

import { Wallet } from "lucide-react";
import { getFinance } from "@/lib/api";
import { formatINR, formatINRCompact, formatMonth, formatPercent } from "@/lib/format";
import { useQuery } from "@/lib/hooks";
import { cn } from "@/lib/utils";
import { MonthlyBarChart } from "@/components/charts/lazy";
import { Card, CardHeader } from "@/components/ui/card";
import { ChartCard, ChartSkeleton } from "@/components/ui/chart-card";
import { PageHeader } from "@/components/ui/page-header";
import { Skeleton, SkeletonGroup } from "@/components/ui/skeleton";
import { EmptyState, ErrorState } from "@/components/ui/states";

/** Expenses: monthly totals for the last 12 months, against revenue. */
export function ExpensesView() {
  const q = useQuery("finance:expenses", () => getFinance({ key: "month" }));
  const monthly = q.data?.monthly ?? [];
  const total = monthly.reduce((s, m) => s + m.expenses, 0);

  return (
    <div className="mx-auto max-w-content">
      <PageHeader
        breadcrumb={[{ label: "Finance", href: "/finance" }, { label: "Expenses" }]}
        title="Expenses"
        description={q.data ? `${formatINRCompact(total)} in the last 12 months` : "Monthly spend against revenue."}
      />
      {q.status === "error" ? (
        <Card>
          <ErrorState thing="expenses" module="finance" error={q.error} onRetry={q.retry} />
        </Card>
      ) : !q.data ? (
        <SkeletonGroup visible={q.showSkeleton} label="Loading expenses">
          <Card className="p-5">
            <Skeleton className="mb-6 h-4 w-40" />
            <ChartSkeleton />
          </Card>
        </SkeletonGroup>
      ) : monthly.every((m) => m.expenses === 0) ? (
        <Card>
          <EmptyState icon={Wallet} title="No expenses recorded" description="Expenses you record will appear here by month." />
        </Card>
      ) : (
        <div className="flex flex-col gap-4">
          <ChartCard
            title="Expenses by month"
            unit="₹ lakh"
            summary={`Expenses by month for the last 12 months. ${formatMonth(monthly[monthly.length - 1].month, true)}: ${formatINR(monthly[monthly.length - 1].expenses)}.`}
            data={{ columns: [{ label: "Month" }, { label: "Expenses", align: "right" }], rows: monthly.map((m) => [formatMonth(m.month, true), formatINR(m.expenses)]) }}
          >
            <MonthlyBarChart data={monthly} series="expenses" />
          </ChartCard>
          <Card>
            <CardHeader title="Monthly summary" />
            <div className="relative overflow-x-auto px-1 pb-2 scrollbar-thin" tabIndex={0} role="region" aria-label="Monthly summary table">
              <table className="w-full min-w-[560px] text-body-sm">
                <caption className="sr-only">Revenue, expenses and margin by month</caption>
                <thead>
                  <tr className="text-caption text-text-secondary">
                    <th scope="col" className="h-10 border-b border-border px-4 text-left font-medium">Month</th>
                    <th scope="col" className="h-10 border-b border-border px-3 text-right font-medium">Revenue</th>
                    <th scope="col" className="h-10 border-b border-border px-3 text-right font-medium">Expenses</th>
                    <th scope="col" className="h-10 border-b border-border px-3 text-right font-medium">Profit</th>
                    <th scope="col" className="h-10 border-b border-border px-4 text-right font-medium">Margin</th>
                  </tr>
                </thead>
                <tbody>
                  {monthly
                    .slice()
                    .reverse()
                    .map((m) => (
                      <tr key={m.month}>
                        <td className="h-12 border-b border-divider px-4 text-text-primary">{formatMonth(m.month, true)}</td>
                        <td className="h-12 border-b border-divider px-3 text-right tabular">{formatINR(m.revenue)}</td>
                        <td className="h-12 border-b border-divider px-3 text-right tabular">{formatINR(m.expenses)}</td>
                        <td className={cn("h-12 border-b border-divider px-3 text-right tabular", m.profit < 0 && "text-danger-fg")}>{formatINR(m.profit)}</td>
                        <td className="h-12 border-b border-divider px-4 text-right tabular">{m.revenue ? formatPercent((m.profit / m.revenue) * 100) : "—"}</td>
                      </tr>
                    ))}
                </tbody>
              </table>
            </div>
          </Card>
        </div>
      )}
    </div>
  );
}
