/**
 * HTTP client for the NEXORA API (live mode).
 *
 * - Sanctum SPA cookie auth: requests carry cookies (`credentials: "include"`); writes send the
 *   XSRF-TOKEN cookie back as `X-XSRF-TOKEN`, fetching `/sanctum/csrf-cookie` first if needed.
 * - Errors arrive as RFC 9457 problem+json and become `ApiError` with a stable `code`.
 * - Writes accept an Idempotency-Key so retries never double-apply.
 */
import { ApiError, emitChange, type ApiErrorCode } from "@/lib/api-core";

export const API_URL = (process.env.NEXT_PUBLIC_API_URL ?? "").replace(/\/+$/, "");
const API_PREFIX = "/api/v1";

type Method = "GET" | "POST" | "PUT" | "PATCH" | "DELETE";

export interface RequestOptions {
  query?: Record<string, string | number | boolean | null | undefined>;
  body?: unknown;
  idempotencyKey?: string;
  signal?: AbortSignal;
  /** Internal: this read was already repeated once after a 429. */
  retried?: boolean;
}

interface Problem {
  type?: string;
  title?: string;
  status?: number;
  detail?: string;
  code?: string;
  errors?: Record<string, string[]>;
  request_id?: string;
}

const STATUS_CODES: Record<number, ApiErrorCode> = {
  401: "unauthenticated",
  403: "forbidden",
  404: "not_found",
  409: "conflict",
  419: "unauthenticated",
  422: "validation",
  429: "rate_limited",
  503: "unavailable",
};

export function codeForStatus(status: number): ApiErrorCode {
  return STATUS_CODES[status] ?? (status >= 500 ? "server" : "network");
}

function readCookie(name: string): string | null {
  if (typeof document === "undefined") return null;
  const match = document.cookie.split("; ").find((c) => c.startsWith(`${name}=`));
  return match ? decodeURIComponent(match.slice(name.length + 1)) : null;
}

async function ensureCsrfCookie() {
  if (readCookie("XSRF-TOKEN")) return;
  const res = await fetch(`${API_URL}/sanctum/csrf-cookie`, { credentials: "include", headers: { Accept: "application/json" } });
  if (!res.ok) throw new ApiError("Couldn't start a secure session with the server.", codeForStatus(res.status), { status: res.status });
}

export function buildUrl(path: string, query?: RequestOptions["query"]) {
  const url = `${API_URL}${API_PREFIX}${path.startsWith("/") ? path : `/${path}`}`;
  if (!query) return url;
  const params = new URLSearchParams();
  for (const [k, v] of Object.entries(query)) if (v !== undefined && v !== null && v !== "") params.append(k, String(v));
  const qs = params.toString();
  return qs ? `${url}?${qs}` : url;
}

/** Turns a failed response into an ApiError, reading problem+json when present. */
export async function toApiError(res: Response): Promise<ApiError> {
  let problem: Problem = {};
  const type = res.headers.get("content-type") ?? "";
  if (type.includes("json")) {
    try {
      problem = (await res.json()) as Problem;
    } catch {
      problem = {};
    }
  }
  const message = problem.detail || problem.title || (res.status >= 500 ? "Something went wrong on our side. Please try again." : `Request failed (${res.status}).`);
  return new ApiError(message, codeForStatus(res.status), {
    status: res.status,
    problem: problem.code,
    fields: problem.errors,
    requestId: problem.request_id ?? res.headers.get("x-request-id") ?? undefined,
  });
}

type Listener = (code: string | undefined) => void;
const unauthenticatedListeners = new Set<Listener>();

/**
 * Called when the API says the session is gone (signed out elsewhere, expired, revoked), so the
 * app can return to the sign-in screen. Not called for the sign-in endpoints themselves.
 */
export function onUnauthenticated(listener: Listener) {
  unauthenticatedListeners.add(listener);
  return () => unauthenticatedListeners.delete(listener);
}

// Identical reads already on their way are shared: after a change several views (the page,
// the sidebar badge) refetch the same thing at once, and each person may make 120 requests a
// minute (spec §6).
const inFlight = new Map<string, Promise<unknown>>();

export function request<T>(method: Method, path: string, opts: RequestOptions = {}): Promise<T> {
  if (method !== "GET" || opts.signal) return send<T>(method, path, opts);
  const key = buildUrl(path, opts.query);
  const shared = inFlight.get(key);
  if (shared) return shared as Promise<T>;
  const p = send<T>(method, path, opts).finally(() => inFlight.delete(key));
  inFlight.set(key, p);
  return p;
}

async function send<T>(method: Method, path: string, opts: RequestOptions = {}): Promise<T> {
  const write = method !== "GET";
  if (write) await ensureCsrfCookie();
  const headers: Record<string, string> = { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" };
  if (opts.body !== undefined) headers["Content-Type"] = "application/json";
  const xsrf = readCookie("XSRF-TOKEN");
  if (write && xsrf) headers["X-XSRF-TOKEN"] = xsrf;
  if (opts.idempotencyKey) headers["Idempotency-Key"] = opts.idempotencyKey;

  let res: Response;
  try {
    res = await fetch(buildUrl(path, opts.query), {
      method,
      headers,
      credentials: "include",
      body: opts.body === undefined ? undefined : JSON.stringify(opts.body),
      signal: opts.signal,
    });
  } catch (err) {
    if (err instanceof DOMException && err.name === "AbortError") throw err;
    throw new ApiError("Can't reach the server. Check your connection and try again.", "network");
  }
  // Over the per-person limit: a read waits as long as the API asks (at most 10 s) and tries
  // once more. Writes are not repeated here; the screen offers Retry.
  if (res.status === 429 && !write && !opts.retried) {
    const wait = Math.min(10, Number(res.headers.get("retry-after")) || 2) * 1000;
    await new Promise((r) => setTimeout(r, wait));
    return send<T>(method, path, { ...opts, retried: true });
  }
  if (!res.ok) {
    const error = await toApiError(res);
    if (res.status === 401 && !path.startsWith("/auth/")) unauthenticatedListeners.forEach((l) => l(error.details.problem));
    throw error;
  }
  if (write) emitChange();
  if (res.status === 204) return undefined as T;
  return (await res.json()) as T;
}

/** Liveness of the API (GET /api/v1/health). */
export function getHealth(signal?: AbortSignal) {
  return request<{ status: "ok"; version: string; time: string }>("GET", "/health", { signal });
}
