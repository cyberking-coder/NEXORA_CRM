import { NextResponse, type NextRequest } from "next/server";

/**
 * Content Security Policy with a fresh nonce per request (D-063). Next.js reads the nonce from the
 * request's CSP header and puts it on its own scripts; 'strict-dynamic' lets those load their chunks.
 * No inline script runs without the nonce. Styles allow 'unsafe-inline' for Radix positioning.
 */
export function middleware(request: NextRequest) {
  const nonce = btoa(crypto.randomUUID());
  const dev = process.env.NODE_ENV === "development";
  const api = (process.env.NEXT_PUBLIC_API_URL ?? "").replace(/\/+$/, "");
  const apiOrigin = api ? new URL(api).origin : "";
  // Files go from the browser straight to storage with a signed URL (D-027), so the bucket's
  // origin may be called too. Nothing else is.
  const upload = (process.env.NEXT_PUBLIC_UPLOAD_ORIGIN ?? "").trim();
  const uploadOrigin = upload ? new URL(upload).origin : "";

  const csp = [
    "default-src 'self'",
    `script-src 'self' 'nonce-${nonce}' 'strict-dynamic'${dev ? " 'unsafe-eval'" : ""}`,
    "style-src 'self' 'unsafe-inline'",
    "img-src 'self' data: blob:",
    "font-src 'self' data:",
    `connect-src 'self'${apiOrigin ? ` ${apiOrigin}` : ""}${uploadOrigin ? ` ${uploadOrigin}` : ""}${dev ? " ws:" : ""}`,
    `form-action 'self'${apiOrigin ? ` ${apiOrigin}` : ""}`,
    "frame-ancestors 'none'",
    "base-uri 'self'",
    "object-src 'none'",
    // Only when the API is on HTTPS: on localhost hosting it would rewrite API calls to https:// (D-063).
    ...(!dev && apiOrigin.startsWith("https:") ? ["upgrade-insecure-requests"] : []),
  ].join("; ");

  const headers = new Headers(request.headers);
  headers.set("x-nonce", nonce);
  headers.set("Content-Security-Policy", csp);
  const response = NextResponse.next({ request: { headers } });
  response.headers.set("Content-Security-Policy", csp);
  return response;
}

export const config = {
  // Pages only: not static assets, image optimisation or prefetches.
  matcher: [{ source: "/((?!_next/static|_next/image|favicon.ico|.*\\.(?:svg|png|jpg|jpeg|webp|ico|woff2?)$).*)", missing: [{ type: "header", key: "next-router-prefetch" }, { type: "header", key: "purpose", value: "prefetch" }] }],
};
