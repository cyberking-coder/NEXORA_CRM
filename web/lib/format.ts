/**
 * NEXORA formatting utilities (spec section 5). Every amount, date, phone number, percent
 * and count shown in the UI goes through this file. No inline formatting in components.
 * All dates are rendered in Asia/Kolkata (IST).
 */

export const TIME_ZONE = "Asia/Kolkata";
const MINUS = "−"; // true minus sign
export const MISSING = "—";

type Maybe<T> = T | null | undefined;

const inrFull = new Intl.NumberFormat("en-IN", {
  style: "currency",
  currency: "INR",
  maximumFractionDigits: 0,
  minimumFractionDigits: 0,
});
const inrPaise = new Intl.NumberFormat("en-IN", {
  style: "currency",
  currency: "INR",
  maximumFractionDigits: 2,
  minimumFractionDigits: 2,
});
const countFormat = new Intl.NumberFormat("en-IN", { maximumFractionDigits: 0 });

function isMissing(value: Maybe<number>): value is null | undefined {
  return value === null || value === undefined || Number.isNaN(value);
}

function withSign(value: number, body: string) {
  return value < 0 ? `${MINUS}${body}` : body;
}

/**
 * Full rupee amount with lakh/crore grouping: ₹12,45,000.
 * Pass `{ paise: true }` on invoices and payments only: ₹12,450.50.
 */
export function formatINR(value: Maybe<number>, options: { paise?: boolean } = {}): string {
  if (isMissing(value)) return MISSING;
  const fmt = options.paise ? inrPaise : inrFull;
  return withSign(value, fmt.format(Math.abs(value)));
}

function compactNumber(n: number) {
  const rounded = Math.round(n * 10) / 10;
  return rounded.toFixed(1).replace(/\.0$/, "");
}

/** Compact rupees for KPIs, chart axes and Kanban totals: ₹1.2 Cr · ₹12.4 L · ₹45,000. Never K/M/B. */
export function formatINRCompact(value: Maybe<number>): string {
  if (isMissing(value)) return MISSING;
  const abs = Math.abs(value);
  let body: string;
  if (abs >= 1_00_00_000) body = `₹${compactNumber(abs / 1_00_00_000)} Cr`;
  else if (abs >= 1_00_000) body = `₹${compactNumber(abs / 1_00_000)} L`;
  else body = inrFull.format(abs);
  return withSign(value, body);
}

/** Value in lakh without the unit, for chart axes whose unit note says "₹ lakh". */
export function formatLakhAxis(value: number): string {
  const lakh = value / 1_00_000;
  return compactNumber(lakh);
}

/** Count with en-IN grouping: 1,240. */
export function formatCount(value: Maybe<number>): string {
  if (isMissing(value)) return MISSING;
  return withSign(value, countFormat.format(Math.abs(value)));
}

/** Range for pagination: "1–25 of 1,240". */
export function formatRange(start: number, end: number, total: number): string {
  if (total === 0) return "0 of 0";
  return `${formatCount(start)}–${formatCount(end)} of ${formatCount(total)}`;
}

/** Percent with 1 decimal: 18.6%. Input is a percentage (18.6), not a ratio. */
export function formatPercent(value: Maybe<number>): string {
  if (isMissing(value)) return MISSING;
  return withSign(value, `${compactNumber(Math.abs(value))}%`);
}

export type Delta = { direction: "up" | "down" | "flat"; symbol: "▲" | "▼" | "—"; text: string };

/** Change vs previous period: "▲ 12.4%" / "▼ 3.1%". Color must never be the only signal. */
export function formatDelta(current: number, previous: number): Delta {
  if (!previous) return { direction: "flat", symbol: "—", text: "No previous data" };
  const pct = ((current - previous) / Math.abs(previous)) * 100;
  const rounded = Math.round(pct * 10) / 10;
  if (rounded === 0) return { direction: "flat", symbol: "—", text: "0%" };
  const direction = rounded > 0 ? "up" : "down";
  return { direction, symbol: direction === "up" ? "▲" : "▼", text: `${compactNumber(Math.abs(rounded))}%` };
}

// ── Dates ───────────────────────────────────────────────────────────────────────────────

type DateInput = Date | string | number;

function toDate(value: DateInput): Date {
  return value instanceof Date ? value : new Date(value);
}

const partsFormatter = new Intl.DateTimeFormat("en-IN", {
  timeZone: TIME_ZONE,
  year: "numeric",
  month: "short",
  day: "numeric",
  weekday: "short",
  hour: "numeric",
  minute: "2-digit",
  hour12: true,
});

type IstParts = { year: string; month: string; day: string; weekday: string; hour: string; minute: string; dayPeriod: string };

function istParts(date: Date): IstParts {
  const out: Record<string, string> = {};
  for (const p of partsFormatter.formatToParts(date)) out[p.type] = p.value;
  return {
    year: out.year,
    // Some ICU builds emit "Sept"; the spec wants three-letter months.
    month: (out.month ?? "").slice(0, 3),
    day: out.day,
    weekday: out.weekday,
    hour: out.hour,
    minute: out.minute,
    dayPeriod: (out.dayPeriod ?? "").toLowerCase().replace(/\./g, ""),
  };
}

function timePart(p: IstParts) {
  return `${p.hour}:${p.minute} ${p.dayPeriod}`;
}

/** "10 Dec 2026" (IST). */
export function formatDate(value: Maybe<DateInput>): string {
  if (value === null || value === undefined || value === "") return MISSING;
  const d = toDate(value);
  if (Number.isNaN(d.getTime())) return MISSING;
  const p = istParts(d);
  return `${p.day} ${p.month} ${p.year}`;
}

/** "10 Dec" (IST) — short form for chart labels and compact lists. */
export function formatDateShort(value: DateInput): string {
  const p = istParts(toDate(value));
  return `${p.day} ${p.month}`;
}

/** "Dec" or "Dec 2026" month label for charts. */
export function formatMonth(value: DateInput, withYear = false): string {
  const p = istParts(toDate(value));
  return withYear ? `${p.month} ${p.year}` : p.month;
}

/** "10 Dec 2026, 4:12 pm" (IST). */
export function formatDateTime(value: Maybe<DateInput>): string {
  if (value === null || value === undefined || value === "") return MISSING;
  const d = toDate(value);
  if (Number.isNaN(d.getTime())) return MISSING;
  const p = istParts(d);
  return `${p.day} ${p.month} ${p.year}, ${timePart(p)}`;
}

/** "4:12 pm" (IST). */
export function formatTime(value: DateInput): string {
  return timePart(istParts(toDate(value)));
}

/** Calendar day key in IST, "2026-12-10". */
export function istDayKey(value: DateInput): string {
  const d = toDate(value);
  const f = new Intl.DateTimeFormat("en-CA", { timeZone: TIME_ZONE, year: "numeric", month: "2-digit", day: "2-digit" });
  return f.format(d);
}

/** Whole IST calendar days between two instants (b − a). */
export function istDayDiff(a: DateInput, b: DateInput): number {
  const ka = Date.parse(`${istDayKey(a)}T00:00:00Z`);
  const kb = Date.parse(`${istDayKey(b)}T00:00:00Z`);
  return Math.round((kb - ka) / 86_400_000);
}

/** Hour of day in IST (0–23). */
export function istHour(value: DateInput = new Date()): number {
  const f = new Intl.DateTimeFormat("en-GB", { timeZone: TIME_ZONE, hour: "numeric", hour12: false });
  return Number(f.format(toDate(value))) % 24;
}

/**
 * Relative time (spec 5): "Just now" · "40 min ago" · "3 h ago" · "Yesterday, 4:12 pm" ·
 * "Mon, 4:12 pm" · else "10 Dec 2026". Always pair with a tooltip showing formatDateTime.
 */
export function formatRelative(value: Maybe<DateInput>, now: DateInput = new Date()): string {
  if (value === null || value === undefined || value === "") return MISSING;
  const d = toDate(value);
  if (Number.isNaN(d.getTime())) return MISSING;
  const n = toDate(now);
  const diffMs = n.getTime() - d.getTime();
  if (diffMs < 0) return formatDateTime(d); // future: absolute
  const minutes = Math.floor(diffMs / 60_000);
  if (minutes < 1) return "Just now";
  if (minutes < 60) return `${minutes} min ago`;
  const hours = Math.floor(minutes / 60);
  const dayDiff = istDayDiff(d, n);
  if (hours < 24 && dayDiff === 0) return `${hours} h ago`;
  const p = istParts(d);
  if (dayDiff === 1) return `Yesterday, ${timePart(p)}`;
  if (hours < 24) return `${hours} h ago`;
  if (dayDiff < 7) return `${p.weekday}, ${timePart(p)}`;
  return formatDate(d);
}

/** Day group label for timelines: "Today", "Yesterday", "8 Dec 2026". */
export function formatDayGroup(value: DateInput, now: DateInput = new Date()): string {
  const diff = istDayDiff(value, now);
  if (diff === 0) return "Today";
  if (diff === 1) return "Yesterday";
  return formatDate(value);
}

/** Due label for tasks and close dates: "Today", "Tomorrow", "Overdue · 8 Dec 2026", or date. */
export function formatDue(value: DateInput, now: DateInput = new Date()): { label: string; tone: "overdue" | "today" | "soon" | "normal" } {
  const diff = istDayDiff(now, value);
  if (diff < 0) return { label: `Overdue · ${formatDate(value)}`, tone: "overdue" };
  if (diff === 0) return { label: "Today", tone: "today" };
  if (diff === 1) return { label: "Tomorrow", tone: "soon" };
  if (diff <= 7) return { label: formatDate(value), tone: "soon" };
  return { label: formatDate(value), tone: "normal" };
}

// ── Phone, identifiers, text ────────────────────────────────────────────────────────────

/** "+91 98765 43210". Returns MISSING for empty input; unknown formats are returned trimmed. */
export function formatPhone(value: Maybe<string>): string {
  if (!value) return MISSING;
  const digits = value.replace(/\D/g, "");
  const national = digits.length === 12 && digits.startsWith("91") ? digits.slice(2) : digits.length === 11 && digits.startsWith("0") ? digits.slice(1) : digits;
  if (national.length === 10) return `+91 ${national.slice(0, 5)} ${national.slice(5)}`;
  return value.trim();
}

/** tel: href in E.164. */
export function phoneHref(value: string): string {
  const digits = value.replace(/\D/g, "");
  const national = digits.length === 12 && digits.startsWith("91") ? digits.slice(2) : digits;
  return `tel:+91${national}`;
}

/** wa.me link for WhatsApp. */
export function whatsappHref(value: string): string {
  const digits = value.replace(/\D/g, "");
  const national = digits.length === 12 && digits.startsWith("91") ? digits.slice(2) : digits;
  return `https://wa.me/91${national}`;
}

/** GSTIN and invoice numbers: uppercase. Render inside a `whitespace-nowrap` element. */
export function formatIdentifier(value: Maybe<string>): string {
  if (!value) return MISSING;
  return value.toUpperCase();
}

/** File size: "240 KB", "1.2 MB". */
export function formatFileSize(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
  return `${compactNumber(bytes / (1024 * 1024))} MB`;
}

/** Text or the missing-value dash. */
export function textOrDash(value: Maybe<string>): string {
  return value && value.trim() ? value : MISSING;
}
