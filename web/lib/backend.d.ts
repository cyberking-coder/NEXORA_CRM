/**
 * `@nexora/backend` is resolved at build time by next.config.ts (and vitest.config.mts) to
 * lib/live/api.ts or the sample-data backend, depending on NEXT_PUBLIC_DATA_MODE.
 */
declare module "@nexora/backend" {
  const backend: import("@/lib/api-contract").Backend;
  export default backend;
}
