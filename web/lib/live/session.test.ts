import { afterEach, describe, expect, it, vi } from "vitest";
import { clearSession, loadSession, sessionTeam, sessionUser } from "./session";
import type { Me } from "./account";

function me(overrides: Partial<Me> = {}): Me {
  return {
    user: { id: "u1", name: "Asha Rao", email: "asha@example.test", phone: null, email_verified: true, two_factor_enabled: true, has_password: true, created_at: "2026-12-01T00:00:00Z" },
    tenant: { id: "t1", name: "Acme", legal_name: null, gstin: null, state_code: null, billing_address: null, status: "active", trial_ends_at: null, timezone: "Asia/Kolkata", fy_start_month: 4, currency: "INR", plan: { code: "trial", name: "Trial" }, lock_version: 0 },
    membership: { id: "m1", role: "Owner", visibility: "all", team: null, lock_version: 0 },
    permissions: ["users.view"],
    two_factor_required: true,
    tenants: [],
    ...overrides,
  };
}

function stubApi(body: Me) {
  const calls: string[] = [];
  vi.stubGlobal(
    "fetch",
    vi.fn(async (input: RequestInfo | URL) => {
      const url = String(input);
      calls.push(url.split("?")[0]);
      const payload = url.includes("/users") ? { data: [{ id: "u2", name: "Ravi K", email: "ravi@example.test", role: "Sales rep", status: "active" }], meta: {} } : body;
      return new Response(JSON.stringify(payload), { status: 200, headers: { "Content-Type": "application/json" } });
    }),
  );
  return calls;
}

describe("live session", () => {
  afterEach(() => {
    clearSession();
    vi.unstubAllGlobals();
  });

  it("maps the signed-in person and loads the member list when allowed", async () => {
    const calls = stubApi(me());
    await loadSession();
    expect(sessionUser()).toMatchObject({ id: "u1", name: "Asha Rao", role: "Owner" });
    expect(sessionTeam().map((m) => m.name)).toEqual(["Ravi K"]);
    expect(calls.some((p) => p.endsWith("/users"))).toBe(true);
  });

  it("skips business data while two-factor set-up is still required", async () => {
    const calls = stubApi(me({ user: { ...me().user, two_factor_enabled: false } }));
    await loadSession();
    expect(calls.some((p) => p.endsWith("/users"))).toBe(false);
    expect(sessionTeam().map((m) => m.id)).toEqual(["u1"]);
  });

  it("forgets everything on sign out", async () => {
    stubApi(me());
    await loadSession();
    clearSession();
    expect(() => sessionUser()).toThrow(/sign in/);
  });
});
