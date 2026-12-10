"use client";

import { ArrowRight, CalendarCheck, History, Plus, Receipt } from "lucide-react";
import Link from "next/link";
import { useMemo, useState } from "react";
import { getDashboard, setTaskDone, type DashboardData, type DateRange, type RangeKey } from "@/lib/api";
import { formatCount, formatDate, formatDelta, formatDue, formatIdentifier, formatINR, formatINRCompact, formatMonth, formatPercent, istHour } from "@/lib/format";
import { useQuery, useUrlState } from "@/lib/hooks";
import { DEAL_STAGE_LABEL } from "@/lib/types";
import { cn, firstName } from "@/lib/utils";
import { HBarList } from "@/components/charts/hbar-list";
import { MonthlyBarChart, SERIES_COLOR, SERIES_LABEL, type Series } from "@/components/charts/monthly-bar-chart";
import { useCreate } from "@/components/forms/create-provider";
import { CreateMenu } from "@/components/shell/create-menu";
import { ActivityTimeline, TimelineSkeleton } from "@/components/ui/activity-timeline";
import { Avatar } from "@/components/ui/avatar";
import { InvoiceStatusBadge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardBody, CardHeader } from "@/components/ui/card";
import { ChartCard, ChartSkeleton } from "@/components/ui/chart-card";
import { Checkbox } from "@/components/ui/checkbox";
import { DateRangePicker } from "@/components/ui/date-range-picker";
import { KpiCard, KpiCardSkeleton } from "@/components/ui/kpi-card";
import { PageHeader } from "@/components/ui/page-header";
import { ProgressBar } from "@/components/ui/progress";
import { SegmentedControl } from "@/components/ui/segmented-control";
import { Skeleton, SkeletonGroup } from "@/components/ui/skeleton";
import { EmptyState, ErrorState } from "@/components/ui/states";
import { Switch } from "@/components/ui/switch";
import { toast } from "@/components/ui/toast";
import { currentUser } from "@/lib/api";

const RANGE_OPTIONS: { value: RangeKey; label: string }[] = [
  { value: "today", label: "Today" },
  { value: "7d", label: "7 days" },
  { value: "month", label: "This month" },
  { value: "quarter", label: "Quarter" },
  { value: "custom", label: "Custom" },
];
const SUBTITLE: Record<RangeKey, string> = {
  today: "Here’s how the business is doing today.",
  "7d": "Here’s how the business did over the last 7 days.",
  month: "Here’s how the business is doing this month.",
  quarter: "Here’s how the business is doing this quarter.",
  custom: "Here’s how the business did in the selected period.",
};

function greeting() {
  const h = istHour(new Date());
  return h < 12 ? "Good morning" : h < 17 ? "Good afternoon" : "Good evening";
}

export function DashboardView() {
  const url = useUrlState();
  const rangeKey = (url.get("range") as RangeKey) || "month";
  const range: DateRange = useMemo(() => ({ key: rangeKey, from: url.get("from") ?? undefined, to: url.get("to") ?? undefined }), [rangeKey, url]);
  const compare = url.get("compare") !== "0";
  const [customOpen, setCustomOpen] = useState(false);
  const q = useQuery(`dashboard:${JSON.stringify(range)}`, () => getDashboard(range));
  const me = currentUser();

  return (
    <div className="mx-auto max-w-content">
      <PageHeader
        title={<span suppressHydrationWarning>{`${greeting()}, ${firstName(me.name)}`}</span>}
        description={SUBTITLE[rangeKey]}
        actions={
          <>
            <SegmentedControl
              label="Date range"
              options={RANGE_OPTIONS}
              value={rangeKey}
              onChange={(v) => {
                if (v === "custom") setCustomOpen(true);
                else url.set({ range: v === "month" ? null : v, from: null, to: null });
              }}
            />
            {(rangeKey === "custom" || customOpen) && (
              <DateRangePicker
                open={customOpen}
                onOpenChange={setCustomOpen}
                value={{ from: range.from, to: range.to }}
                onChange={(r) => url.set({ range: "custom", from: r.from?.slice(0, 10), to: r.to?.slice(0, 10) })}
              />
            )}
            <Switch label="Compare to previous period" checked={compare} onCheckedChange={(c) => url.set({ compare: c ? null : "0" })} />
            <div className="max-sm:hidden">
              <CreateMenu variant="primary" />
            </div>
          </>
        }
      />
      <div className="fixed bottom-20 right-4 z-20 sm:hidden">
        <CreateMenu variant="primary" fab />
      </div>

      {q.status === "error" ? (
        <Card>
          <ErrorState thing="the dashboard" module="the dashboard" error={q.error} onRetry={q.retry} />
        </Card>
      ) : (
        <DashboardGrid data={q.data} loading={q.status === "loading"} showSkeleton={q.showSkeleton} compare={compare} />
      )}
    </div>
  );
}

function DashboardGrid({ data, loading, showSkeleton, compare }: { data?: DashboardData; loading: boolean; showSkeleton: boolean; compare: boolean }) {
  const openCreate = useCreate();
  const [series, setSeries] = useState<Series>("revenue");
  const [months, setMonths] = useState<"6" | "12">("6");
  const [completed, setCompleted] = useState<Set<string>>(new Set());

  if (loading || !data) {
    return (
      <SkeletonGroup visible={showSkeleton} label="Loading dashboard">
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
          {[0, 1, 2, 3].map((i) => (
            <KpiCardSkeleton key={i} />
          ))}
        </div>
        <div className="mt-4 grid grid-cols-1 gap-4 xl:grid-cols-12">
          <Card className="xl:col-span-8">
            <CardBody>
              <Skeleton className="mb-6 h-4 w-40" />
              <ChartSkeleton />
            </CardBody>
          </Card>
          <Card className="xl:col-span-4">
            <CardBody className="flex flex-col gap-6">
              <Skeleton className="h-4 w-32" />
              {[0, 1, 2, 3].map((i) => (
                <Skeleton key={i} className="h-6 w-full" />
              ))}
            </CardBody>
          </Card>
        </div>
      </SkeletonGroup>
    );
  }

  const d = data;
  const isEmpty = d.monthly.length === 0;
  const delta = (k: { value: number; previous: number }) => (compare ? formatDelta(k.value, k.previous) : null);
  const monthly = d.monthly.slice(months === "6" ? -6 : -12);
  const totalPipeline = d.stages.reduce((s, x) => s + x.value, 0);
  const funnelTop = d.funnel[0]?.count ?? 0;
  const tasks = d.upcomingTasks.filter((t) => !completed.has(t.id));

  const completeTask = async (id: string, title: string) => {
    setCompleted((s) => new Set(s).add(id));
    try {
      await setTaskDone(id, true);
      toast.success("Task completed", {
        description: title,
        onUndo: async () => {
          setCompleted((s) => {
            const n = new Set(s);
            n.delete(id);
            return n;
          });
          try {
            await setTaskDone(id, false);
          } catch (e) {
            console.error(e);
            toast.error("Couldn’t restore the task");
          }
        },
      });
    } catch (e) {
      console.error(e);
      setCompleted((s) => {
        const n = new Set(s);
        n.delete(id);
        return n;
      });
      toast.error("Couldn’t complete the task", { onRetry: () => completeTask(id, title) });
    }
  };

  return (
    <div className="flex flex-col gap-4">
      {/* Row 2 — KPIs */}
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <KpiCard label="Revenue collected" value={formatINRCompact(d.revenue.value)} delta={delta(d.revenue)} deltaContext={d.rangeLabel} spark={d.revenue.spark} href="/finance/payments" />
        <KpiCard
          label="Open pipeline value"
          value={formatINRCompact(d.pipeline.value)}
          delta={delta(d.pipeline)}
          deltaContext={d.rangeLabel}
          subline={`${formatCount(d.pipeline.activeDeals)} active deals`}
          href="/pipeline"
        />
        <KpiCard label="Lead conversion rate" value={formatPercent(d.conversion.value)} delta={delta(d.conversion)} deltaContext={d.rangeLabel} href="/contacts?status=Customer" />
        <KpiCard
          label="Outstanding"
          value={formatINRCompact(d.outstanding.value)}
          delta={delta(d.outstanding)}
          positiveIsGood={false}
          deltaContext={d.rangeLabel}
          subline={d.outstanding.overdue > 0 ? `${formatINR(d.outstanding.overdue)} overdue` : undefined}
          sublineTone="warning"
          href="/finance?tab=overdue"
        />
      </div>

      {/* Row 3 — Revenue analytics · Sales pipeline */}
      <div className="grid grid-cols-1 gap-4 xl:grid-cols-12">
        <ChartCard
          className="xl:col-span-8"
          title="Revenue analytics"
          unit="₹ lakh"
          summary={
            monthly.length
              ? `${SERIES_LABEL[series]} by month for the last ${months} months. ${formatMonth(monthly[monthly.length - 1].month, true)}: ${formatINR(monthly[monthly.length - 1][series])}.`
              : "No data"
          }
          controls={
            <>
              <SegmentedControl
                label="Series"
                options={(["revenue", "expenses", "profit"] as Series[]).map((s) => ({
                  value: s,
                  label: (
                    <>
                      <span className="size-2 rounded-full" style={{ background: SERIES_COLOR[s] }} aria-hidden="true" />
                      {SERIES_LABEL[s]}
                    </>
                  ),
                }))}
                value={series}
                onChange={setSeries}
              />
              <SegmentedControl
                label="Months"
                options={[
                  { value: "6", label: "6 months" },
                  { value: "12", label: "12 months" },
                ]}
                value={months}
                onChange={setMonths}
              />
            </>
          }
          data={{
            columns: [{ label: "Month" }, { label: "Revenue", align: "right" }, { label: "Expenses", align: "right" }, { label: "Profit", align: "right" }],
            rows: monthly.map((m) => [formatMonth(m.month, true), formatINR(m.revenue), formatINR(m.expenses), formatINR(m.profit)]),
          }}
        >
          {isEmpty ? <EmptyState compact icon={Receipt} title="No revenue yet" description="Payments you record will appear here." /> : <MonthlyBarChart data={monthly} series={series} />}
        </ChartCard>

        <ChartCard
          className="xl:col-span-4"
          title="Sales pipeline"
          summary={`Open deals by stage: ${d.stages.map((s) => `${DEAL_STAGE_LABEL[s.stage]} ${s.count} deals, ${formatINRCompact(s.value)}`).join("; ")}.`}
          headerAction={
            <Button variant="link" size="sm" asChild>
              <Link href="/pipeline">
                Open board <ArrowRight className="size-4" strokeWidth={1.5} aria-hidden="true" />
              </Link>
            </Button>
          }
          data={{
            columns: [{ label: "Stage" }, { label: "Deals", align: "right" }, { label: "Value", align: "right" }],
            rows: d.stages.map((s) => [DEAL_STAGE_LABEL[s.stage], formatCount(s.count), formatINR(s.value)]),
          }}
          footer={
            d.stages.length ? (
              <span className="flex justify-between tabular">
                <span>{formatCount(d.pipeline.activeDeals)} open deals</span>
                <span className="font-medium text-text-primary">{formatINRCompact(totalPipeline)}</span>
              </span>
            ) : undefined
          }
        >
          {d.stages.length === 0 ? (
            <EmptyState compact icon={ArrowRight} title="No deals yet" description="Create a deal to start tracking your sales." action={<Button variant="primary" onClick={() => openCreate("deal")} icon={<Plus strokeWidth={1.5} aria-hidden="true" />}>New deal</Button>} />
          ) : (
            <div className="px-2 pt-2">
              <HBarList rows={d.stages.map((s) => ({ key: s.stage, label: DEAL_STAGE_LABEL[s.stage], value: s.value, meta: `${formatCount(s.count)} · ${formatINRCompact(s.value)}` }))} />
            </div>
          )}
        </ChartCard>
      </div>

      {/* Row 4 — Lead conversion · Outstanding invoices */}
      <div className="grid grid-cols-1 gap-4 lg:grid-cols-12">
        <ChartCard
          className="lg:col-span-5 xl:col-span-4"
          title="Lead conversion"
          summary={`Lead funnel: ${d.funnel.map((f) => `${f.label} ${f.count}`).join(", ")}.`}
          data={{
            columns: [{ label: "Step" }, { label: "Count", align: "right" }, { label: "Step conversion", align: "right" }],
            rows: d.funnel.map((f, i) => [f.label, formatCount(f.count), i === 0 ? "—" : formatPercent(d.funnel[i - 1].count ? (f.count / d.funnel[i - 1].count) * 100 : 0)]),
          }}
          footer={d.topSource ? `Top lead source: ${d.topSource.source} (${formatCount(d.topSource.won)} won)` : undefined}
        >
          {funnelTop === 0 ? (
            <EmptyState compact icon={ArrowRight} title="No leads yet" description="New contacts will appear here as leads." />
          ) : (
            <div className="px-2 pt-2">
              <HBarList
                max={funnelTop}
                rows={d.funnel.map((f, i) => ({
                  key: f.label,
                  label: f.label,
                  value: f.count,
                  meta: i === 0 ? formatCount(f.count) : `${formatCount(f.count)} · ${formatPercent(d.funnel[i - 1].count ? (f.count / d.funnel[i - 1].count) * 100 : 0)}`,
                }))}
              />
            </div>
          )}
        </ChartCard>

        <Card className="lg:col-span-7 xl:col-span-8">
          <CardHeader
            title="Outstanding invoices"
            actions={
              <Button variant="link" size="sm" asChild>
                <Link href="/finance?tab=overdue">
                  View all <ArrowRight className="size-4" strokeWidth={1.5} aria-hidden="true" />
                </Link>
              </Button>
            }
          />
          {d.outstandingInvoices.length === 0 ? (
            <EmptyState compact icon={Receipt} title="Nothing outstanding" description="Every sent invoice has been paid." />
          ) : (
            <div className="relative mt-2 overflow-x-auto px-1 pb-2 scrollbar-thin">
              <table className="w-full min-w-[560px] text-body-sm">
                <caption className="sr-only">Top 5 outstanding invoices, overdue first</caption>
                <thead>
                  <tr className="text-caption text-text-secondary">
                    <th scope="col" className="h-10 border-b border-border px-4 text-left font-medium">Invoice</th>
                    <th scope="col" className="h-10 border-b border-border px-3 text-left font-medium">Customer</th>
                    <th scope="col" className="h-10 border-b border-border px-3 text-left font-medium">Due date</th>
                    <th scope="col" className="h-10 border-b border-border px-3 text-right font-medium">Amount</th>
                    <th scope="col" className="h-10 border-b border-border px-4 text-left font-medium">Status</th>
                  </tr>
                </thead>
                <tbody>
                  {d.outstandingInvoices.map((inv) => (
                    <tr key={inv.id} className="hover:bg-subtle">
                      <td className="h-12 border-b border-divider px-4">
                        <Link href={`/finance?invoice=${inv.id}`} className="whitespace-nowrap font-medium text-text-primary hover:text-primary-600 hover:underline">
                          {formatIdentifier(inv.number)}
                        </Link>
                      </td>
                      <td className="h-12 max-w-48 truncate border-b border-divider px-3" title={inv.customerName}>
                        {inv.customerName}
                      </td>
                      <td className={cn("h-12 whitespace-nowrap border-b border-divider px-3 tabular", inv.isOverdue && "text-danger-fg")}>{formatDate(inv.dueDate)}</td>
                      <td className="h-12 border-b border-divider px-3 text-right tabular">{formatINR(inv.balance)}</td>
                      <td className="h-12 border-b border-divider px-4">
                        <InvoiceStatusBadge status={inv.isOverdue ? "Overdue" : inv.displayStatus} />
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </Card>
      </div>

      {/* Row 5 — Activity · Tasks · Team */}
      <div className="grid grid-cols-1 gap-4 lg:grid-cols-2 xl:grid-cols-3">
        <Card>
          <CardHeader title="Recent activity" />
          <CardBody>
            {d.recentActivity.length === 0 ? (
              <EmptyState compact icon={History} title="No activity yet" description="Calls, emails and notes will appear here." />
            ) : (
              <ActivityTimeline items={d.recentActivity} showContact />
            )}
          </CardBody>
        </Card>

        <Card>
          <CardHeader
            title="Upcoming tasks"
            actions={
              <Button variant="link" size="sm" asChild>
                <Link href="/tasks">
                  View all <ArrowRight className="size-4" strokeWidth={1.5} aria-hidden="true" />
                </Link>
              </Button>
            }
          />
          <CardBody className="pt-2">
            {tasks.length === 0 ? (
              <EmptyState
                compact
                icon={CalendarCheck}
                title="You’re all caught up"
                description="No tasks due."
                action={
                  <Button variant="primary" onClick={() => openCreate("task")} icon={<Plus strokeWidth={1.5} aria-hidden="true" />}>
                    Add task
                  </Button>
                }
              />
            ) : (
              <ul className="flex flex-col divide-y divide-divider">
                {tasks.map((t) => {
                  const due = formatDue(t.dueAt);
                  return (
                    <li key={t.id} className="flex items-start gap-3 py-3">
                      <Checkbox className="mt-0.5" aria-label={`Mark “${t.title}” as done`} checked={false} onCheckedChange={() => completeTask(t.id, t.title)} />
                      <div className="min-w-0 flex-1">
                        <p className="text-body text-text-primary">{t.title}</p>
                        <p className="mt-0.5 flex flex-wrap gap-x-1 text-caption font-medium text-text-secondary">
                          <span className={cn(due.tone === "overdue" && "text-danger-fg", due.tone === "today" && "font-semibold text-text-primary")}>{due.label}</span>
                          {t.contactName && t.contactId && (
                            <>
                              <span aria-hidden="true">·</span>
                              <Link href={`/contacts/${t.contactId}`} className="truncate hover:text-text-primary hover:underline">
                                {t.contactName}
                              </Link>
                            </>
                          )}
                        </p>
                      </div>
                    </li>
                  );
                })}
              </ul>
            )}
          </CardBody>
        </Card>

        <Card className="lg:col-span-2 xl:col-span-1">
          <CardHeader title="Team performance" description="Won value this month vs target" />
          <CardBody>
            {d.team.length === 0 ? (
              <EmptyState compact icon={CalendarCheck} title="No team data yet" description="Won deals will appear here by owner." />
            ) : (
              <ol className="flex flex-col gap-4">
                {d.team.map(({ member, won }) => (
                  <li key={member.id} className="flex items-center gap-3">
                    <Avatar name={member.name} size={32} />
                    <div className="min-w-0 flex-1">
                      <div className="flex items-baseline justify-between gap-2">
                        <span className="truncate text-body font-medium text-text-primary">{member.name}</span>
                        <span className="shrink-0 text-body-sm text-text-primary tabular">{formatINRCompact(won)}</span>
                      </div>
                      <ProgressBar className="mt-1.5" value={won} max={member.target} label={`${member.name}: ${formatINRCompact(won)} of ${formatINRCompact(member.target)} target`} />
                      <p className="mt-1 text-caption font-medium text-text-secondary tabular">
                        {formatPercent(member.target ? (won / member.target) * 100 : 0)} of {formatINRCompact(member.target)}
                      </p>
                    </div>
                  </li>
                ))}
              </ol>
            )}
          </CardBody>
        </Card>
      </div>
    </div>
  );
}
