"use client";

import { Bar, BarChart, CartesianGrid, Cell, ReferenceLine, ResponsiveContainer, Tooltip, XAxis, YAxis } from "recharts";
import { formatINR, formatLakhAxis, formatMonth } from "@/lib/format";
import { chartAxisTick, chartColors } from "@/lib/tokens";
import { ChartTooltip } from "./chart-tooltip";

export type Series = "revenue" | "expenses" | "profit";
export const SERIES_LABEL: Record<Series, string> = { revenue: "Revenue", expenses: "Expenses", profit: "Profit" };
export const SERIES_COLOR: Record<Series, string> = { revenue: chartColors.revenue, expenses: chartColors.expenses, profit: chartColors.profit };

/**
 * Monthly bars, one series at a time: current month in the series colour, other months tinted
 * (indigo 200 for revenue), y-axis in lakh, max 6 gridlines (spec 8.1).
 */
export function MonthlyBarChart({ data, series, height = 240 }: { data: { month: string; revenue: number; expenses: number; profit: number }[]; series: Series; height?: number }) {
  const color = SERIES_COLOR[series];
  const rows = data.map((d, i) => ({ ...d, label: formatMonth(d.month), full: formatMonth(d.month, true), __color: i === data.length - 1 ? color : series === "revenue" ? chartColors.other : color }));
  return (
    <ResponsiveContainer width="100%" height={height}>
      <BarChart data={rows} margin={{ top: 8, right: 8, bottom: 0, left: 0 }} accessibilityLayer>
        <CartesianGrid vertical={false} stroke={chartColors.grid} />
        <XAxis dataKey="label" tickLine={false} axisLine={{ stroke: chartColors.axis }} tick={chartAxisTick} />
        <YAxis tickLine={false} axisLine={false} tick={chartAxisTick} tickFormatter={(v: number) => formatLakhAxis(v)} width={40} tickCount={6} />
        {series === "profit" && <ReferenceLine y={0} stroke={chartColors.axis} />}
        <Tooltip
          cursor={{ fill: chartColors.cursor }}
          content={<ChartTooltip formatValue={(v) => formatINR(v)} formatLabel={(l) => rows.find((r) => r.label === l)?.full ?? l} />}
        />
        <Bar dataKey={series} name={SERIES_LABEL[series]} radius={[4, 4, 0, 0]} maxBarSize={40} isAnimationActive={false}>
          {rows.map((r, i) => (
            <Cell key={r.month} fill={r.__color} fillOpacity={i === rows.length - 1 || series === "revenue" ? 1 : 0.4} />
          ))}
        </Bar>
      </BarChart>
    </ResponsiveContainer>
  );
}
