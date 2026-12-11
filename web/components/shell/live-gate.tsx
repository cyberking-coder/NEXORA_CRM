"use client";

import { Lock } from "lucide-react";
import { useEffect, useState } from "react";
import { getHealth } from "@/lib/live/http";

type ApiStatus = { state: "checking" } | { state: "up"; version: string } | { state: "down"; message: string };

/**
 * Live mode before sign-in exists (Phase 1): the screens need a signed-in user, which arrives
 * with the login screen in Phase 2. Until then this page replaces the app and reports whether
 * the API answers, so a staging deploy can be checked end to end without inventing any data.
 */
export function LiveGate() {
  const [status, setStatus] = useState<ApiStatus>({ state: "checking" });
  useEffect(() => {
    const ctrl = new AbortController();
    getHealth(ctrl.signal)
      .then((h) => setStatus({ state: "up", version: h.version }))
      .catch((e: unknown) => {
        if (!ctrl.signal.aborted) setStatus({ state: "down", message: e instanceof Error ? e.message : "Unknown error" });
      });
    return () => ctrl.abort();
  }, []);

  return (
    <main id="main" className="flex min-h-dvh items-center justify-center bg-subtle px-4">
      {/* Same layout as EmptyState, with the page's h1 as its title. */}
      <div className="mx-auto flex max-w-empty flex-col items-center px-4 py-12 text-center">
        <Lock className="size-10 text-text-secondary" strokeWidth={1.5} aria-hidden="true" />
        <h1 className="mt-3 text-h2 text-text-primary">Sign-in isn’t available yet</h1>
        <p className="mt-1 text-body-sm text-text-secondary">This build uses the live NEXORA API. The sign-in screen arrives in the next release.</p>
        <p role="status" className="mt-4 text-body-sm text-text-secondary">
          {status.state === "checking" && "Checking the API…"}
          {status.state === "up" && `API reachable (version ${status.version}).`}
          {status.state === "down" && `API not reachable: ${status.message}`}
        </p>
      </div>
    </main>
  );
}
