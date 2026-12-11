"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState, type FormEvent } from "react";
import { Button } from "@/components/ui/button";
import { Field, Input } from "@/components/ui/field";
import { API_URL } from "@/lib/live/http";
import { authProviders, login, sendLoginCode, verifyLoginCode, type SignInResult } from "@/lib/live/account";
import { AuthCard, FormMessage } from "./auth-shell";
import { fieldErrors, formError, REDIRECT_ERRORS, safeNext } from "./errors";
import { PasswordInput } from "./password-input";

type Providers = Awaited<ReturnType<typeof authProviders>>;

export function LoginForm() {
  const router = useRouter();
  const params = useSearchParams();
  const next = safeNext(params.get("next"));
  const [mode, setMode] = useState<"password" | "code">("password");
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [code, setCode] = useState("");
  const [codeSent, setCodeSent] = useState(false);
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [message, setMessage] = useState<string | null>(REDIRECT_ERRORS[params.get("error") ?? ""] ?? null);
  const [providers, setProviders] = useState<Providers | null>(null);

  useEffect(() => {
    authProviders().then(setProviders).catch(() => setProviders(null));
  }, []);

  function finish(result: SignInResult) {
    if (result.status === "two_factor_required") router.push(`/login/two-factor?next=${encodeURIComponent(next)}`);
    else router.replace(next);
  }

  async function run(action: () => Promise<void>) {
    setBusy(true);
    setErrors({});
    setMessage(null);
    try {
      await action();
    } catch (e) {
      setErrors(fieldErrors(e));
      setMessage(formError(e));
    } finally {
      setBusy(false);
    }
  }

  const onPassword = (e: FormEvent) => {
    e.preventDefault();
    void run(async () => finish(await login(email.trim(), password)));
  };
  const onSendCode = (e: FormEvent) => {
    e.preventDefault();
    void run(async () => {
      await sendLoginCode(email.trim());
      setCodeSent(true);
    });
  };
  const onVerifyCode = (e: FormEvent) => {
    e.preventDefault();
    void run(async () => finish(await verifyLoginCode(email.trim(), code.trim())));
  };

  const googleReady = providers?.google.status === "connected";

  return (
    <AuthCard
      title="Sign in"
      description="Welcome back to NEXORA."
      footer={
        providers?.registration ? (
          <>
            New to NEXORA?{" "}
            <Link href="/signup" className="font-medium text-primary-600 hover:underline">
              Create an account
            </Link>
          </>
        ) : undefined
      }
    >
      {message && <FormMessage>{message}</FormMessage>}

      {mode === "password" ? (
        <form onSubmit={onPassword} noValidate className="flex flex-col gap-4">
          <Field label="Email" error={errors.email} required>
            <Input type="email" autoComplete="username" value={email} onChange={(e) => setEmail(e.target.value)} required />
          </Field>
          <Field label="Password" error={errors.password} required>
            <PasswordInput autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} required />
          </Field>
          <div className="-mt-2 text-right">
            <Link href="/forgot-password" className="text-body-sm font-medium text-primary-600 hover:underline">
              Forgot password?
            </Link>
          </div>
          <Button type="submit" variant="primary" loading={busy} className="w-full">
            Sign in
          </Button>
        </form>
      ) : (
        <form onSubmit={codeSent ? onVerifyCode : onSendCode} noValidate className="flex flex-col gap-4">
          <Field label="Email" error={errors.email} required>
            <Input type="email" autoComplete="username" value={email} onChange={(e) => setEmail(e.target.value)} disabled={codeSent} required />
          </Field>
          {codeSent && (
            <>
              <FormMessage tone="info">If {email.trim()} has a NEXORA account, we’ve emailed it a 6-digit code. It expires in 10 minutes.</FormMessage>
              <Field label="Sign-in code" error={errors.code} required>
                <Input inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={code} onChange={(e) => setCode(e.target.value)} required />
              </Field>
            </>
          )}
          <Button type="submit" variant="primary" loading={busy} className="w-full">
            {codeSent ? "Sign in" : "Email me a code"}
          </Button>
        </form>
      )}

      <div className="my-6 flex items-center gap-3 text-caption text-text-secondary" aria-hidden="true">
        <span className="h-px flex-1 bg-divider" />
        or
        <span className="h-px flex-1 bg-divider" />
      </div>

      <div className="flex flex-col gap-2">
        <Button
          variant="secondary"
          className="w-full"
          onClick={() => {
            setMode(mode === "password" ? "code" : "password");
            setCodeSent(false);
            setMessage(null);
            setErrors({});
          }}
        >
          {mode === "password" ? "Sign in with an email code" : "Sign in with a password"}
        </Button>
        {googleReady ? (
          <Button variant="secondary" className="w-full" asChild>
            <a href={`${API_URL}/auth/google/redirect`}>Sign in with Google</a>
          </Button>
        ) : (
          <>
            <Button variant="secondary" className="w-full" disabled aria-describedby="google-status">
              Sign in with Google
            </Button>
            <p id="google-status" className="text-center text-caption text-text-secondary">
              {providers ? "Awaiting configuration" : "Checking…"}
            </p>
          </>
        )}
      </div>
    </AuthCard>
  );
}
