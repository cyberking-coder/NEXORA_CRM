import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { ApiError, subscribe } from "@/lib/api-core";
import { buildUrl, codeForStatus, request, toApiError } from "./http";

function jsonResponse(status: number, body: unknown, type = "application/json") {
  return new Response(JSON.stringify(body), { status, headers: { "content-type": type } });
}

describe("codeForStatus", () => {
  it("maps HTTP statuses to stable client codes", () => {
    expect(codeForStatus(401)).toBe("unauthenticated");
    expect(codeForStatus(403)).toBe("forbidden");
    expect(codeForStatus(404)).toBe("not_found");
    expect(codeForStatus(409)).toBe("conflict");
    expect(codeForStatus(419)).toBe("unauthenticated");
    expect(codeForStatus(422)).toBe("validation");
    expect(codeForStatus(429)).toBe("rate_limited");
    expect(codeForStatus(503)).toBe("unavailable");
    expect(codeForStatus(500)).toBe("server");
  });
});

describe("buildUrl", () => {
  it("prefixes /api/v1 and drops empty query values", () => {
    expect(buildUrl("/contacts", { "filter[status]": "New", q: "", page: 2, x: undefined })).toBe("/api/v1/contacts?filter%5Bstatus%5D=New&page=2");
  });
});

describe("toApiError", () => {
  it("reads RFC 9457 problem details", async () => {
    const err = await toApiError(
      jsonResponse(
        422,
        { type: "https://nexora.in/problems/validation", title: "Invalid data", status: 422, detail: "Email is already used.", code: "contact.duplicate", errors: { email: ["Taken"] }, request_id: "r-1" },
        "application/problem+json",
      ),
    );
    expect(err).toBeInstanceOf(ApiError);
    expect(err.code).toBe("validation");
    expect(err.message).toBe("Email is already used.");
    expect(err.details).toEqual({ status: 422, problem: "contact.duplicate", fields: { email: ["Taken"] }, requestId: "r-1" });
  });

  it("falls back to a generic message for non-JSON server errors", async () => {
    const err = await toApiError(new Response("<html>", { status: 502, headers: { "content-type": "text/html" } }));
    expect(err.code).toBe("server");
    expect(err.message).toMatch(/Something went wrong/);
  });
});

describe("request", () => {
  const fetchMock = vi.fn<typeof fetch>();
  beforeEach(() => {
    vi.stubGlobal("fetch", fetchMock);
    vi.stubGlobal("document", { cookie: "theme=x; XSRF-TOKEN=abc%3D%3D" });
  });
  afterEach(() => {
    fetchMock.mockReset();
    vi.unstubAllGlobals();
  });

  it("sends cookies, the XSRF header and the idempotency key on writes, then notifies listeners", async () => {
    fetchMock.mockResolvedValue(jsonResponse(201, { data: { id: "01J" } }));
    const changed = vi.fn();
    const unsubscribe = subscribe(changed);
    const res = await request<{ data: { id: string } }>("POST", "/contacts", { body: { name: "A" }, idempotencyKey: "k-1" });
    await new Promise((r) => setTimeout(r, 200)); // refreshes are batched (150 ms)
    unsubscribe();
    expect(res.data.id).toBe("01J");
    const [url, init] = fetchMock.mock.calls[0];
    expect(url).toBe("/api/v1/contacts");
    expect(init?.credentials).toBe("include");
    expect(init?.headers).toMatchObject({ "X-XSRF-TOKEN": "abc==", "Idempotency-Key": "k-1", "Content-Type": "application/json", Accept: "application/json" });
    expect(init?.body).toBe(JSON.stringify({ name: "A" }));
    expect(changed).toHaveBeenCalledTimes(1);
  });

  it("does not send the XSRF header or notify on reads", async () => {
    fetchMock.mockResolvedValue(jsonResponse(200, { data: [] }));
    const changed = vi.fn();
    const unsubscribe = subscribe(changed);
    await request("GET", "/contacts");
    await new Promise((r) => setTimeout(r, 200));
    unsubscribe();
    expect(fetchMock.mock.calls[0][1]?.headers).not.toHaveProperty("X-XSRF-TOKEN");
    expect(changed).not.toHaveBeenCalled();
  });

  it("shares identical reads already in flight", async () => {
    fetchMock.mockImplementation(async () => jsonResponse(200, { data: [] }));
    const [a, b] = await Promise.all([request("GET", "/tasks", { query: { per_page: 100 } }), request("GET", "/tasks", { query: { per_page: 100 } })]);
    expect(a).toEqual(b);
    expect(fetchMock).toHaveBeenCalledTimes(1);
    await request("GET", "/tasks", { query: { per_page: 100 } });
    expect(fetchMock).toHaveBeenCalledTimes(2);
  });

  it("refreshes open views once after several writes in a row", async () => {
    fetchMock.mockImplementation(async () => jsonResponse(200, { data: {} }));
    const changed = vi.fn();
    const unsubscribe = subscribe(changed);
    await request("POST", "/bulk", { body: {} });
    await request("POST", "/bulk/x/undo", { body: {} });
    await new Promise((r) => setTimeout(r, 200));
    unsubscribe();
    expect(changed).toHaveBeenCalledTimes(1);
  });

  it("repeats a read once after 429, waiting as the API asks; never repeats a write", async () => {
    const limited = () => new Response(JSON.stringify({ title: "Too many requests", code: "rate_limited" }), { status: 429, headers: { "content-type": "application/problem+json", "retry-after": "0.01" } });
    fetchMock.mockResolvedValueOnce(limited()).mockResolvedValueOnce(jsonResponse(200, { data: [1] }));
    await expect(request("GET", "/contacts")).resolves.toEqual({ data: [1] });
    expect(fetchMock).toHaveBeenCalledTimes(2);

    fetchMock.mockClear();
    fetchMock.mockResolvedValue(limited());
    await expect(request("POST", "/contacts", { body: {} })).rejects.toMatchObject({ code: "rate_limited" });
    expect(fetchMock).toHaveBeenCalledTimes(1);
  });

  it("fetches the CSRF cookie before the first write when it is missing", async () => {
    vi.stubGlobal("document", { cookie: "" });
    fetchMock.mockResolvedValueOnce(new Response(null, { status: 204 })).mockResolvedValueOnce(new Response(null, { status: 204 }));
    await request("DELETE", "/contacts/1");
    expect(fetchMock.mock.calls[0][0]).toBe("/sanctum/csrf-cookie");
    expect(fetchMock.mock.calls[1][0]).toBe("/api/v1/contacts/1");
  });

  it("turns network failures into a network ApiError", async () => {
    fetchMock.mockRejectedValue(new TypeError("Failed to fetch"));
    await expect(request("GET", "/health")).rejects.toMatchObject({ name: "ApiError", code: "network" });
  });

  it("rejects with the problem details on HTTP errors", async () => {
    fetchMock.mockResolvedValue(jsonResponse(409, { title: "Conflict", detail: "Changed by someone else.", code: "record.stale" }, "application/problem+json"));
    await expect(request("PATCH", "/contacts/1", { body: {} })).rejects.toMatchObject({ code: "conflict", message: "Changed by someone else." });
  });
});
