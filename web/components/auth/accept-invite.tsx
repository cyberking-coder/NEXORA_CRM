"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState, type FormEvent } from "react";
import { ApiError } from "@/lib/api";
import { Button } from "@/components/ui/button";
import { Field, Input } from "@/components/ui/field";
import { Spinner } from "@/components/ui/spinner";
import { acceptInvitation, getMe, previewInvitation, switchTenant } from "@/lib/live/account";
import { AuthCard, FormMessage } from "./auth-shell";
import { fieldErrors, formError } from "./errors";
import { PasswordInput } from "./password-input";

type Preview = Awaited<ReturnType<typeof previewInvitation>>;

export function AcceptInvite() {
  const router = useRouter();
  const token = useSearchParams().get("token") ?? "";
  const [preview, setPreview] = useState<Preview | null>(null);
  const [signedInAs, setSignedInAs] = useState<string | null>(null);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [values, setValues] = useState({ name: "", password: "", password_confirmation: "" });
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [message, setMessage] = useState<string | null>(null);

  useEffect(() => {
    if (!token) {
      setLoadError("This invitation link is incomplete. Ask for a new one.");
      return;
    }
    previewInvitation(token)
      .then(setPreview)
      .catch((e: unknown) => setLoadError(e instanceof ApiError ? e.message : "Couldn’t open this invitation."));
    getMe()
      .then((me) => setSignedInAs(me.user.email))
      .catch(() => setSignedInAs(null));
  }, [token]);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    setErrors({});
    setMessage(null);
    try {
      const result = await acceptInvitation(preview?.account_exists ? { token } : { token, ...values });
      // Open the business they just joined.
      if (preview?.account_exists) await switchTenant(result.tenant);
      router.replace("/");
    } catch (err) {
      setErrors(fieldErrors(err));
      setMessage(formError(err));
    } finally {
      setBusy(false);
    }
  }

  if (loadError) {
    return (
      <AuthCard title="Invitation not valid" footer={<Link href="/login" className="font-medium text-primary-600 hover:underline">Go to sign in</Link>}>
        <FormMessage>{loadError}</FormMessage>
      </AuthCard>
    );
  }
  if (!preview) {
    return (
      <AuthCard title="Opening your invitation">
        <p role="status" className="flex items-center gap-2 text-body-sm text-text-secondary">
          <Spinner /> Loading…
        </p>
      </AuthCard>
    );
  }

  const description = `${preview.invited_by} invited ${preview.email} to join ${preview.business} as ${preview.role}.`;
  const next = `/accept-invite?token=${encodeURIComponent(token)}`;

  if (preview.account_exists && signedInAs?.toLowerCase() !== preview.email.toLowerCase()) {
    return (
      <AuthCard title={`Join ${preview.business}`} description={description}>
        <FormMessage tone="info">
          {signedInAs ? `You’re signed in as ${signedInAs}. Sign out, then sign in as ${preview.email} to accept.` : `Sign in as ${preview.email} to accept.`}
        </FormMessage>
        <Button asChild className="w-full">
          <Link href={`/login?next=${encodeURIComponent(next)}`}>Sign in</Link>
        </Button>
      </AuthCard>
    );
  }

  return (
    <AuthCard title={`Join ${preview.business}`} description={description}>
      {message && <FormMessage>{message}</FormMessage>}
      <form onSubmit={submit} noValidate className="flex flex-col gap-4">
        {!preview.account_exists && (
          <>
            <Field label="Email">
              <Input value={preview.email} disabled readOnly />
            </Field>
            <Field label="Your name" error={errors.name} required>
              <Input autoComplete="name" value={values.name} onChange={(e) => setValues((v) => ({ ...v, name: e.target.value }))} required />
            </Field>
            <Field label="Password" error={errors.password} helper="At least 10 characters." required>
              <PasswordInput autoComplete="new-password" value={values.password} onChange={(e) => setValues((v) => ({ ...v, password: e.target.value }))} required />
            </Field>
            <Field label="Confirm password" error={errors.password_confirmation} required>
              <PasswordInput autoComplete="new-password" value={values.password_confirmation} onChange={(e) => setValues((v) => ({ ...v, password_confirmation: e.target.value }))} required />
            </Field>
          </>
        )}
        <Button type="submit" variant="primary" loading={busy} className="w-full">
          Accept invitation
        </Button>
      </form>
    </AuthCard>
  );
}
