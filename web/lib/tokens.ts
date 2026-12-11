/**
 * JavaScript mirror of the design tokens in app/globals.css, for consumers that cannot read
 * CSS variables (Recharts SVG attributes). Keep in sync with globals.css — spec 4.5.
 */
export const chartColors = {
  categorical: ["#4F46E5", "#0EA5E9", "#F59E0B", "#10B981", "#EC4899", "#64748B"],
  current: "#4F46E5",
  other: "#C7D2FE",
  revenue: "#4F46E5",
  expenses: "#F59E0B",
  profit: "#10B981",
  grid: "#EEF0F4",
  axis: "#CBD0DA",
  axisLabel: "#5B6475",
  cursor: "#F8F9FB",
} as const;

export const chartAxisTick = { fill: chartColors.axisLabel, fontSize: 12 } as const;

/** Breakpoints (spec 4.13), in px. */
export const breakpoints = { tablet: 640, laptop: 1024, desktop: 1280 } as const;

/** Delay before a skeleton is shown, to avoid flicker (spec 9). */
export const SKELETON_DELAY_MS = 200;
/** Debounce for search inputs (spec 7). */
export const SEARCH_DEBOUNCE_MS = 300;
/** Toast auto-dismiss (spec 7). */
export const TOAST_DURATION_MS = 4000;
