"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useState, type FormEvent } from "react";
import { Button } from "@/components/ui/button";
import { Field, Input } from "@/components/ui/field";
import { forgotPassword, resetPassword } from "@/lib/live/account";
import { AuthCard, FormMessage } from "./auth-shell";
import { fieldErrors, formError } from "./errors";
import { PasswordInput } from "./password-input";

const backToSignIn = (
  <Link href="/login" className="font-medium text-primary-600 hover:underline">
    Back to sign in
  </Link>
);

export function ForgotPasswordForm() {
  const [email, setEmail] = useState("");
  const [busy, setBusy] = useState(false);
  const [sent, setSent] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fieldError, setFieldError] = useState<string | undefined>();

  async function submit(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    setFieldError(undefined);
    try {
      await forgotPassword(email.trim());
      setSent(true);
    } catch (err) {
      setFieldError(fieldErrors(err).email);
      setError(formError(err));
    } finally {
      setBusy(false);
    }
  }

  return (
    <AuthCard title="Reset your password" description="We’ll email you a link to choose a new password." footer={backToSignIn}>
      {sent ? (
        <FormMessage tone="success">If {email.trim()} has a NEXORA account, a reset link is on its way. The link expires in 60 minutes.</FormMessage>
      ) : (
        <>
          {error && <FormMessage>{error}</FormMessage>}
          <form onSubmit={submit} noValidate className="flex flex-col gap-4">
            <Field label="Email" error={fieldError} required>
              <Input type="email" autoComplete="username" value={email} onChange={(e) => setEmail(e.target.value)} required />
            </Field>
            <Button type="submit" variant="primary" loading={busy} className="w-full">
              Email me a link
            </Button>
          </form>
        </>
      )}
    </AuthCard>
  );
}

export function ResetPasswordForm() {
  const params = useSearchParams();
  const token = params.get("token") ?? "";
  const email = params.get("email") ?? "";
  const [password, setPassword] = useState("");
  const [confirmation, setConfirmation] = useState("");
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [error, setError] = useState<string | null>(token ? null : "This reset link is incomplete. Ask for a new one.");

  async function submit(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    setErrors({});
    setError(null);
    try {
      await resetPassword({ token, email, password, password_confirmation: confirmation });
      setDone(true);
    } catch (err) {
      const fields = fieldErrors(err);
      setErrors(fields);
      setError(fields.token ?? fields.email ?? formError(err));
    } finally {
      setBusy(false);
    }
  }

  if (done) {
    return (
      <AuthCard title="Password changed" description="You’ve been signed out everywhere. Sign in with your new password.">
        <Button asChild className="w-full">
          <Link href="/login">Sign in</Link>
        </Button>
      </AuthCard>
    );
  }

  return (
    <AuthCard title="Choose a new password" description={email ? `For ${email}` : undefined} footer={backToSignIn}>
      {error && <FormMessage>{error}</FormMessage>}
      <form onSubmit={submit} noValidate className="flex flex-col gap-4">
        <Field label="New password" error={errors.password} helper="At least 10 characters." required>
          <PasswordInput autoComplete="new-password" value={password} onChange={(e) => setPassword(e.target.value)} required />
        </Field>
        <Field label="Confirm new password" error={errors.password_confirmation} required>
          <PasswordInput autoComplete="new-password" value={confirmation} onChange={(e) => setConfirmation(e.target.value)} required />
        </Field>
        <Button type="submit" variant="primary" loading={busy} disabled={!token} className="w-full">
          Change password
        </Button>
      </form>
    </AuthCard>
  );
}
