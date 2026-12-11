"use client";

import { CloudOff } from "lucide-react";
import { useEffect, useState } from "react";
import { getHealth } from "@/lib/live/http";
import { Button } from "@/components/ui/button";

type ApiStatus = { state: "checking" } | { state: "up"; version: string } | { state: "down"; message: string };

/**
 * Live mode when the session can't be loaded for a reason other than being signed out:
 * reports whether the API answers at all, and offers a retry. Never shows invented data.
 */
export function LiveGate({ onRetry }: { onRetry?: () => void }) {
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
        <CloudOff className="size-10 text-text-secondary" strokeWidth={1.5} aria-hidden="true" />
        <h1 className="mt-3 text-h2 text-text-primary">Couldn’t open your workspace</h1>
        <p className="mt-1 text-body-sm text-text-secondary">NEXORA didn’t answer as expected. Check your connection and try again.</p>
        <p role="status" className="mt-4 text-body-sm text-text-secondary">
          {status.state === "checking" && "Checking the API…"}
          {status.state === "up" && `API reachable (version ${status.version}).`}
          {status.state === "down" && `API not reachable: ${status.message}`}
        </p>
        {onRetry && (
          <Button variant="secondary" className="mt-4" onClick={onRetry}>
            Retry
          </Button>
        )}
      </div>
    </main>
  );
}
