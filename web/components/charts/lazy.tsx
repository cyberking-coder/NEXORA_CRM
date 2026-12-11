"use client";

import dynamic from "next/dynamic";
import { ChartSkeleton } from "@/components/ui/chart-card";

/**
 * Recharts is the heaviest dependency; load chart components after first paint so KPIs and
 * tables render sooner. The skeleton keeps the chart's height, so nothing shifts.
 */
export const MonthlyBarChart = dynamic(() => import("./monthly-bar-chart").then((m) => m.MonthlyBarChart), { ssr: false, loading: () => <ChartSkeleton /> });
export const GroupedMonthlyChart = dynamic(() => import("./grouped-monthly-chart").then((m) => m.GroupedMonthlyChart), { ssr: false, loading: () => <ChartSkeleton height={260} /> });
