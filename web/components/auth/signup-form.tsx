"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { Button } from "@/components/ui/button";
import { Field, Input } from "@/components/ui/field";
import { register } from "@/lib/live/account";
import { AuthCard, FormMessage } from "./auth-shell";
import { fieldErrors, formError } from "./errors";
import { PasswordInput } from "./password-input";

const EMPTY = { name: "", company_name: "", email: "", phone: "", password: "", password_confirmation: "" };

export function SignupForm() {
  const router = useRouter();
  const [values, setValues] = useState(EMPTY);
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [message, setMessage] = useState<string | null>(null);
  const bind = (key: keyof typeof EMPTY) => ({ value: values[key], onChange: (e: { target: { value: string } }) => setValues((v) => ({ ...v, [key]: e.target.value })) });

  async function submit(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    setErrors({});
    setMessage(null);
    try {
      await register({ ...values, email: values.email.trim(), phone: values.phone.trim() || undefined });
      // Owners set up two-factor authentication next; the app takes them there.
      router.replace("/");
    } catch (err) {
      setErrors(fieldErrors(err));
      setMessage(formError(err));
    } finally {
      setBusy(false);
    }
  }

  return (
    <AuthCard
      title="Create your account"
      description="Start a 14-day trial for your business."
      footer={
        <>
          Already have an account?{" "}
          <Link href="/login" className="font-medium text-primary-600 hover:underline">
            Sign in
          </Link>
        </>
      }
    >
      {message && <FormMessage>{message}</FormMessage>}
      <form onSubmit={submit} noValidate className="flex flex-col gap-4">
        <Field label="Your name" error={errors.name} required>
          <Input autoComplete="name" {...bind("name")} required />
        </Field>
        <Field label="Business name" error={errors.company_name} required>
          <Input autoComplete="organization" {...bind("company_name")} required />
        </Field>
        <Field label="Work email" error={errors.email} required>
          <Input type="email" autoComplete="email" {...bind("email")} required />
        </Field>
        <Field label="Mobile number" error={errors.phone} helper="Optional">
          <Input type="tel" autoComplete="tel" prefix="+91" {...bind("phone")} />
        </Field>
        <Field label="Password" error={errors.password} helper="At least 10 characters." required>
          <PasswordInput autoComplete="new-password" {...bind("password")} required />
        </Field>
        <Field label="Confirm password" error={errors.password_confirmation} required>
          <PasswordInput autoComplete="new-password" {...bind("password_confirmation")} required />
        </Field>
        <Button type="submit" variant="primary" loading={busy} className="w-full">
          Create account
        </Button>
      </form>
    </AuthCard>
  );
}
