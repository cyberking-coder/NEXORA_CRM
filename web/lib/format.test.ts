import { describe, expect, it } from "vitest";
import {
  formatCount,
  formatDate,
  formatDateTime,
  formatDelta,
  formatINR,
  formatINRCompact,
  formatPercent,
  formatPhone,
  formatRange,
  formatRelative,
  formatIdentifier,
} from "./format";

// 10 Dec 2026, 4:12 pm IST = 10:42 UTC
const T = new Date("2026-12-10T10:42:00Z");

describe("formatINR", () => {
  it("uses lakh/crore grouping without decimals", () => {
    expect(formatINR(1245000)).toBe("₹12,45,000");
    expect(formatINR(12345678)).toBe("₹1,23,45,678");
  });
  it("shows paise when asked", () => {
    expect(formatINR(12450.5, { paise: true })).toBe("₹12,450.50");
  });
  it("uses a true minus sign", () => {
    expect(formatINR(-4500)).toBe("−₹4,500");
  });
  it("returns a dash for missing values", () => {
    expect(formatINR(null)).toBe("—");
    expect(formatINR(undefined)).toBe("—");
  });
});

describe("formatINRCompact", () => {
  it("uses Cr and L, never K/M/B", () => {
    expect(formatINRCompact(12_000_000)).toBe("₹1.2 Cr");
    expect(formatINRCompact(1_240_000)).toBe("₹12.4 L");
    expect(formatINRCompact(1_00_000)).toBe("₹1 L");
    expect(formatINRCompact(1_00_00_000)).toBe("₹1 Cr");
    expect(formatINRCompact(45000)).toBe("₹45,000");
    expect(formatINRCompact(-6_210_000)).toBe("−₹62.1 L");
  });
});

describe("numbers", () => {
  it("formats counts, ranges and percents", () => {
    expect(formatCount(1240)).toBe("1,240");
    expect(formatRange(1, 25, 1240)).toBe("1–25 of 1,240");
    expect(formatPercent(18.64)).toBe("18.6%");
    expect(formatPercent(20)).toBe("20%");
  });
  it("formats deltas with arrows", () => {
    expect(formatDelta(112.4, 100)).toMatchObject({ symbol: "▲", text: "12.4%", direction: "up" });
    expect(formatDelta(96.9, 100)).toMatchObject({ symbol: "▼", text: "3.1%", direction: "down" });
  });
});

describe("dates (IST)", () => {
  it("formats absolute dates", () => {
    expect(formatDate(T)).toBe("10 Dec 2026");
    expect(formatDateTime(T)).toBe("10 Dec 2026, 4:12 pm");
    // 20:00 UTC on 9 Dec is 1:30 am on 10 Dec in IST
    expect(formatDate("2026-12-09T20:00:00Z")).toBe("10 Dec 2026");
  });
  it("formats relative times", () => {
    expect(formatRelative(new Date(T.getTime() - 20_000), T)).toBe("Just now");
    expect(formatRelative(new Date(T.getTime() - 40 * 60_000), T)).toBe("40 min ago");
    expect(formatRelative(new Date(T.getTime() - 3 * 3_600_000), T)).toBe("3 h ago");
    expect(formatRelative(new Date(T.getTime() - 24 * 3_600_000), T)).toBe("Yesterday, 4:12 pm");
    expect(formatRelative("2026-12-07T10:42:00Z", T)).toBe("Mon, 4:12 pm");
    expect(formatRelative("2026-11-20T10:42:00Z", T)).toBe("20 Nov 2026");
  });
});

describe("identifiers", () => {
  it("formats phone numbers", () => {
    expect(formatPhone("9876543210")).toBe("+91 98765 43210");
    expect(formatPhone("+91-98765-43210")).toBe("+91 98765 43210");
    expect(formatPhone("")).toBe("—");
  });
  it("uppercases GSTIN", () => {
    expect(formatIdentifier("27aapfu0939f1zv")).toBe("27AAPFU0939F1ZV");
  });
});
