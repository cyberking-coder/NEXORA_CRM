import { describe, expect, it } from "vitest";
import { ApiError } from "@/lib/api";
import { fieldErrors, formError, safeNext } from "./errors";

describe("auth form helpers", () => {
  it("follows only same-site paths after sign-in", () => {
    expect(safeNext("/contacts?x=1")).toBe("/contacts?x=1");
    expect(safeNext("//evil.example")).toBe("/");
    expect(safeNext("https://evil.example")).toBe("/");
    expect(safeNext(null)).toBe("/");
  });

  it("puts 422 field messages on fields and nothing at the top", () => {
    const err = new ApiError("Invalid", "validation", { fields: { email: ["Enter a valid email."] } });
    expect(fieldErrors(err)).toEqual({ email: "Enter a valid email." });
    expect(formError(err)).toBeNull();
  });

  it("explains network and lockout problems", () => {
    expect(formError(new ApiError("x", "network"))).toMatch(/Can’t reach NEXORA/);
    expect(formError(new ApiError("Too many failed sign-ins. Try again in 15 minutes.", "rate_limited", { problem: "auth.locked" }))).toMatch(/15 minutes/);
    expect(formError(new Error("boom"))).toMatch(/Something went wrong/);
  });
});
