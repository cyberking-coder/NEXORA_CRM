"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useState, type FormEvent } from "react";
import { ApiError } from "@/lib/api";
import { Button } from "@/components/ui/button";
import { Field, Input } from "@/components/ui/field";
import { twoFactorChallenge } from "@/lib/live/account";
import { AuthCard, FormMessage } from "./auth-shell";
import { fieldErrors, formError, safeNext } from "./errors";

export function TwoFactorForm() {
  const router = useRouter();
  const next = safeNext(useSearchParams().get("next"));
  const [recovery, setRecovery] = useState(false);
  const [value, setValue] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [expired, setExpired] = useState(false);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await twoFactorChallenge(recovery ? { recovery_code: value.trim() } : { code: value.trim() });
      router.replace(next);
    } catch (err) {
      const problem = err instanceof ApiError ? err.details.problem : undefined;
      if (problem === "auth.two_factor_expired" || problem === "auth.locked") setExpired(true);
      setError(Object.values(fieldErrors(err))[0] ?? formError(err));
    } finally {
      setBusy(false);
    }
  }

  return (
    <AuthCard
      title="Two-factor check"
      description={recovery ? "Enter one of the recovery codes you saved when you set up two-factor authentication." : "Enter the 6-digit code from your authenticator app."}
      footer={
        <Link href="/login" className="font-medium text-primary-600 hover:underline">
          Back to sign in
        </Link>
      }
    >
      {error && <FormMessage>{error}</FormMessage>}
      {expired ? (
        <Button asChild className="w-full">
          <Link href="/login">Sign in again</Link>
        </Button>
      ) : (
        <form onSubmit={submit} noValidate className="flex flex-col gap-4">
          <Field label={recovery ? "Recovery code" : "Authentication code"} required>
            <Input
              key={recovery ? "recovery" : "code"}
              inputMode={recovery ? "text" : "numeric"}
              autoComplete="one-time-code"
              maxLength={recovery ? 11 : 6}
              value={value}
              onChange={(e) => setValue(e.target.value)}
              autoFocus
              required
            />
          </Field>
          <Button type="submit" variant="primary" loading={busy} className="w-full">
            Verify
          </Button>
          <Button
            variant="link"
            className="self-center"
            onClick={() => {
              setRecovery(!recovery);
              setValue("");
              setError(null);
            }}
          >
            {recovery ? "Use your authenticator app" : "Use a recovery code"}
          </Button>
        </form>
      )}
    </AuthCard>
  );
}
