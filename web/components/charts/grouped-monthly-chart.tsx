"use client";

import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from "recharts";
import { formatINR, formatLakhAxis, formatMonth } from "@/lib/format";
import { chartAxisTick, chartColors } from "@/lib/tokens";
import { ChartTooltip } from "./chart-tooltip";

/** Revenue vs expenses, grouped bars per month (spec 8.5). Y-axis in lakh. */
export function GroupedMonthlyChart({ data, height = 260 }: { data: { month: string; revenue: number; expenses: number }[]; height?: number }) {
  const rows = data.map((d) => ({ ...d, label: formatMonth(d.month), full: formatMonth(d.month, true) }));
  return (
    <ResponsiveContainer width="100%" height={height}>
      <BarChart data={rows} margin={{ top: 8, right: 8, bottom: 0, left: 0 }} barGap={2} accessibilityLayer>
        <CartesianGrid vertical={false} stroke={chartColors.grid} />
        <XAxis dataKey="label" tickLine={false} axisLine={{ stroke: chartColors.axis }} tick={chartAxisTick} interval="preserveStartEnd" />
        <YAxis tickLine={false} axisLine={false} tick={chartAxisTick} tickFormatter={(v: number) => formatLakhAxis(v)} width={40} tickCount={6} />
        <Tooltip
          cursor={{ fill: chartColors.cursor }}
          content={<ChartTooltip formatValue={(v) => formatINR(v)} formatLabel={(l) => rows.find((r) => r.label === l)?.full ?? l} />}
        />
        <Bar dataKey="revenue" name="Revenue" fill={chartColors.revenue} radius={[4, 4, 0, 0]} maxBarSize={20} isAnimationActive={false} />
        <Bar dataKey="expenses" name="Expenses" fill={chartColors.expenses} radius={[4, 4, 0, 0]} maxBarSize={20} isAnimationActive={false} />
      </BarChart>
    </ResponsiveContainer>
  );
}
