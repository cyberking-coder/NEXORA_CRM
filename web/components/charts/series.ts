import { chartColors } from "@/lib/tokens";

export type Series = "revenue" | "expenses" | "profit";
export const SERIES_LABEL: Record<Series, string> = { revenue: "Revenue", expenses: "Expenses", profit: "Profit" };
export const SERIES_COLOR: Record<Series, string> = { revenue: chartColors.revenue, expenses: chartColors.expenses, profit: chartColors.profit };
