"use client";

import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { Spinner } from "@/components/ui/spinner";
import { getMe, logout, type Me } from "@/lib/live/account";
import { Button } from "@/components/ui/button";
import { AuthCard } from "./auth-shell";
import { TwoFactorSetup } from "./two-factor-setup";

/** Owners and Admins land here until two-factor authentication is on (D-031). */
export function SetupTwoFactorPage() {
  const router = useRouter();
  const [me, setMe] = useState<Me | null>(null);

  useEffect(() => {
    getMe()
      .then((m) => (m.user.two_factor_enabled ? router.replace("/") : setMe(m)))
      .catch(() => router.replace("/login"));
  }, [router]);

  return (
    <AuthCard
      title="Protect your account"
      description={me ? `As ${me.membership?.role ?? "an admin"} of ${me.tenant?.name ?? "your business"}, you need two-factor authentication. It takes about a minute.` : undefined}
      footer={
        <Button
          variant="link"
          onClick={() => {
            void logout().finally(() => router.replace("/login"));
          }}
        >
          Sign out
        </Button>
      }
    >
      {me ? (
        <TwoFactorSetup hasPassword={me.user.has_password} onDone={() => router.replace("/")} />
      ) : (
        <p role="status" className="flex items-center gap-2 text-body-sm text-text-secondary">
          <Spinner /> Loading…
        </p>
      )}
    </AuthCard>
  );
}
