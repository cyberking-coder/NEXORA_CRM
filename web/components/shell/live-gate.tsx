"use client";

import { Lock } from "lucide-react";
import { useEffect, useState } from "react";
import { EmptyState } from "@/components/ui/states";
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
      <h1 className="sr-only">NEXORA</h1>
      <EmptyState
        icon={Lock}
        title="Sign-in isn’t available yet"
        description="This build uses the live NEXORA API. The sign-in screen arrives in the next release."
        action={
          <p role="status" className="text-body-sm text-text-secondary">
            {status.state === "checking" && "Checking the API…"}
            {status.state === "up" && `API reachable (version ${status.version}).`}
            {status.state === "down" && `API not reachable: ${status.message}`}
          </p>
        }
      />
    </main>
  );
}
