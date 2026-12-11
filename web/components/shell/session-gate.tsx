"use client";

import { Building2, Lock } from "lucide-react";
import { usePathname, useRouter } from "next/navigation";
import { useCallback, useEffect, useState, type ReactNode } from "react";
import { ApiError } from "@/lib/api";
import { logout, switchTenant, type Me } from "@/lib/live/account";
import { onUnauthenticated } from "@/lib/live/http";
import { clearSession, loadSession } from "@/lib/live/session";
import { Button } from "@/components/ui/button";
import { Spinner } from "@/components/ui/spinner";
import { LiveGate } from "./live-gate";

type State = { status: "loading" } | { status: "ready"; me: Me } | { status: "offline"; error: ApiError };

/**
 * Live mode: nothing renders until GET /me says who is signed in and in which business.
 * Signed out → /login; Owner/Admin without two-factor → /setup-two-factor; no usable business →
 * an explanation. A session that ends later (revoked, expired) also returns to /login.
 */
export function SessionGate({ children }: { children: ReactNode }) {
  const router = useRouter();
  const pathname = usePathname();
  const [state, setState] = useState<State>({ status: "loading" });

  const toLogin = useCallback(() => {
    clearSession();
    router.replace(`/login?next=${encodeURIComponent(pathname || "/")}`);
  }, [router, pathname]);

  const load = useCallback(() => {
    setState({ status: "loading" });
    loadSession()
      .then((me) => {
        if (me.two_factor_required && !me.user.two_factor_enabled) router.replace("/setup-two-factor");
        else setState({ status: "ready", me });
      })
      .catch((e: unknown) => {
        const error = e instanceof ApiError ? e : new ApiError(String(e));
        if (error.code === "unauthenticated") toLogin();
        else setState({ status: "offline", error });
      });
    // Load once per mount; navigation inside the app keeps the session.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  useEffect(load, [load]);
  useEffect(() => {
    const off = onUnauthenticated(toLogin);
    return () => {
      off();
    };
  }, [toLogin]);

  if (state.status === "offline") return <LiveGate onRetry={load} />;
  if (state.status === "loading") {
    return (
      <main id="main" className="flex min-h-dvh items-center justify-center bg-app">
        <p role="status" className="flex items-center gap-2 text-body-sm text-text-secondary">
          <Spinner className="size-5" /> Loading your workspace…
        </p>
      </main>
    );
  }

  const { me } = state;
  if (!me.tenant) return <NoBusiness me={me} title="You’re not part of a business yet" body="Ask an Owner or Admin to invite you, or create your own account." />;
  if (me.tenant.status === "suspended" || me.tenant.status === "cancelled") {
    return <NoBusiness me={me} title={`${me.tenant.name} is ${me.tenant.status}`} body="Nobody can use this business account right now. Contact NEXORA support to restore access." />;
  }
  return <>{children}</>;
}

function NoBusiness({ me, title, body }: { me: Me; title: string; body: string }) {
  const router = useRouter();
  const others = me.tenants.filter((t) => !t.current && (t.status === "trial" || t.status === "active"));
  return (
    <main id="main" className="flex min-h-dvh items-center justify-center bg-app px-4">
      <div className="mx-auto flex max-w-empty flex-col items-center py-12 text-center">
        {me.tenant ? <Lock className="size-10 text-text-secondary" strokeWidth={1.5} aria-hidden /> : <Building2 className="size-10 text-text-secondary" strokeWidth={1.5} aria-hidden />}
        <h1 className="mt-3 text-h2 text-text-primary">{title}</h1>
        <p className="mt-1 text-body-sm text-text-secondary">{body}</p>
        <div className="mt-4 flex flex-col items-center gap-2">
          {others.map((t) => (
            <Button key={t.id} variant="secondary" onClick={() => void switchTenant(t.id).then(() => window.location.assign("/"))}>
              Open {t.name}
            </Button>
          ))}
          <Button variant="link" onClick={() => void logout().finally(() => router.replace("/login"))}>
            Sign out of {me.user.email}
          </Button>
        </div>
      </div>
    </main>
  );
}
