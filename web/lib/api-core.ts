/**
 * Pieces of the data layer shared by every backend (sample data and live API):
 * the error type, the change bus that lets open views refetch after a write, IST date-range
 * maths used for labels, and the weighted forecast helper.
 */
import { DEAL_STAGE_PROBABILITY, type Deal } from "@/lib/types";
import type { DateRange, ResolvedRange } from "@/lib/api-contract";

// ── Errors ──────────────────────────────────────────────────────────────────────────────

export type ApiErrorCode =
  | "network"
  | "forbidden"
  | "not_found"
  | "validation"
  | "conflict"
  | "rate_limited"
  | "unauthenticated"
  | "unavailable"
  | "server";

export interface ApiErrorDetails {
  /** HTTP status, when the error came from the server. */
  status?: number;
  /** Stable problem type code from the API (RFC 9457 `code`), e.g. `integration.awaiting_configuration`. */
  problem?: string;
  /** Field errors from a 422 response, keyed by field name. */
  fields?: Record<string, string[]>;
  /** Request id echoed by the API, quoted in support tickets. */
  requestId?: string;
}

export class ApiError extends Error {
  constructor(
    message: string,
    public readonly code: ApiErrorCode = "network",
    public readonly details: ApiErrorDetails = {},
  ) {
    super(message);
    this.name = "ApiError";
  }
}

// ── Change bus (lets every open view refresh after a mutation) ─────────────────────────

type Listener = () => void;
const listeners = new Set<Listener>();
export function subscribe(listener: Listener) {
  listeners.add(listener);
  return () => {
    listeners.delete(listener);
  };
}
// Several writes in a row (a bulk change and its undo, a document upload) refresh open views
// once: every open list refetches on a change, and the API allows 120 requests a minute per
// person (spec §6).
const CHANGE_DEBOUNCE_MS = 150;
let pendingChange: ReturnType<typeof setTimeout> | null = null;
export function emitChange() {
  if (pendingChange) clearTimeout(pendingChange);
  pendingChange = setTimeout(() => {
    pendingChange = null;
    listeners.forEach((l) => l());
  }, CHANGE_DEBOUNCE_MS);
}

// ── IST date ranges ─────────────────────────────────────────────────────────────────────

export const MIN = 60_000;
export const HOUR = 60 * MIN;
export const DAY = 24 * HOUR;
const IST = 5.5 * HOUR;

export function istStartOfDay(ms: number) {
  const ist = new Date(ms + IST);
  return Date.UTC(ist.getUTCFullYear(), ist.getUTCMonth(), ist.getUTCDate()) - IST;
}
export function istMonthStart(ms: number, offset = 0) {
  const ist = new Date(ms + IST);
  return Date.UTC(ist.getUTCFullYear(), ist.getUTCMonth() + offset, 1) - IST;
}
function istQuarterStart(ms: number) {
  const ist = new Date(ms + IST);
  const m = ist.getUTCMonth();
  return Date.UTC(ist.getUTCFullYear(), m - (m % 3), 1) - IST;
}

/** Resolves a range key to the current and comparison periods (IST day boundaries). */
export function resolveRange(range: DateRange, at = Date.now()): ResolvedRange {
  switch (range.key) {
    case "today": {
      const start = istStartOfDay(at);
      return { start, end: at, prevStart: start - DAY, prevEnd: at - DAY, label: "vs yesterday" };
    }
    case "7d": {
      const start = istStartOfDay(at) - 6 * DAY;
      return { start, end: at, prevStart: start - 7 * DAY, prevEnd: start, label: "vs previous 7 days" };
    }
    case "quarter": {
      const start = istQuarterStart(at);
      const prevStart = istQuarterStart(start - DAY);
      return { start, end: at, prevStart, prevEnd: prevStart + (at - start), label: "vs last quarter" };
    }
    case "custom": {
      const start = range.from ? istStartOfDay(Date.parse(range.from)) : istMonthStart(at);
      const end = range.to ? istStartOfDay(Date.parse(range.to)) + DAY - 1 : at;
      const len = end - start;
      return { start, end, prevStart: start - len - 1, prevEnd: start - 1, label: "vs previous period" };
    }
    case "month":
    default: {
      const start = istMonthStart(at);
      const prevStart = istMonthStart(at, -1);
      return { start, end: at, prevStart, prevEnd: prevStart + (at - start), label: "vs last month" };
    }
  }
}

/** Sum of open deal values weighted by stage probability. */
export function weightedForecast(deals: Deal[]) {
  return deals.filter((d) => d.stage !== "won" && d.stage !== "lost").reduce((s, d) => s + d.value * DEAL_STAGE_PROBABILITY[d.stage], 0);
}
