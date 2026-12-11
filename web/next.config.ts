import path from "node:path";
import type { NextConfig } from "next";

/**
 * NEXT_PUBLIC_DATA_MODE picks the data backend at build time (docs/DECISIONS.md D-004, D-047):
 *   live  the Laravel API; sample data is not bundled at all
 *   mock  in-memory sample data with a "Demo data" banner (default when unset)
 */
const raw = process.env.NEXT_PUBLIC_DATA_MODE ?? "mock";
if (raw !== "live" && raw !== "mock") {
  throw new Error(`NEXT_PUBLIC_DATA_MODE must be "live" or "mock" (got "${raw}").`);
}
const DATA_MODE = raw;
const backendFile = DATA_MODE === "live" ? "lib/live/api.ts" : "lib/mock/api.ts";

const securityHeaders = [
  { key: "X-Content-Type-Options", value: "nosniff" },
  { key: "X-Frame-Options", value: "DENY" },
  { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
  { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=(), payment=()" },
  { key: "Strict-Transport-Security", value: "max-age=31536000; includeSubDomains" },
];

const nextConfig: NextConfig = {
  reactStrictMode: true,
  poweredByHeader: false,
  devIndicators: false,
  env: { NEXT_PUBLIC_DATA_MODE: DATA_MODE },
  async headers() {
    return [{ source: "/:path*", headers: securityHeaders }];
  },
  webpack(config) {
    config.resolve.alias = { ...config.resolve.alias, "@nexora/backend$": path.resolve(process.cwd(), backendFile) };
    // Separate build caches per data mode, so a live build never reuses demo modules or vice versa.
    if (config.cache && typeof config.cache === "object") config.cache = { ...config.cache, name: `${config.cache.name ?? "default"}-${DATA_MODE}` };
    return config;
  },
  turbopack: { resolveAlias: { "@nexora/backend": `./${backendFile}` } },
};

export default nextConfig;
