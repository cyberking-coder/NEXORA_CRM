"use client";

import { useState, type FormEvent } from "react";
import { FormMessage } from "@/components/auth/auth-shell";
import { formError } from "@/components/auth/errors";
import { PasswordInput } from "@/components/auth/password-input";
import { TwoFactorSetup } from "@/components/auth/two-factor-setup";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ConfirmDialog } from "@/components/ui/dialog";
import { Field, Input } from "@/components/ui/field";
import { toast } from "@/components/ui/toast";
import { formatDateTime, formatRelative } from "@/lib/format";
import { useQuery } from "@/lib/hooks";
import { changePassword, disableTwoFactor, listSessions, newRecoveryCodes, revokeOtherSessions, revokeSession, sendEmailVerification, verifyEmail } from "@/lib/live/account";
import { loadSession, session } from "@/lib/live/session";
import { QueryView, Section, useAction } from "./shared";

export function SecuritySection() {
  const [, refresh] = useState(0);
  const reload = () => void loadSession().then(() => refresh((n) => n + 1));
  const me = session()!;
  return (
    <div className="flex flex-col gap-6">
      {!me.user.email_verified && <EmailVerification onVerified={reload} />}
      <PasswordBlock hasPassword={me.user.has_password} />
      <TwoFactorBlock enabled={me.user.two_factor_enabled} required={me.two_factor_required} hasPassword={me.user.has_password} onChanged={reload} />
      <SessionsBlock />
    </div>
  );
}

function EmailVerification({ onVerified }: { onVerified: () => void }) {
  const [sent, setSent] = useState(false);
  const [code, setCode] = useState("");
  const act = useAction();
  return (
    <Section title="Verify your email" description="We’ll send a 6-digit code to confirm this address is yours.">
      {act.error && <FormMessage>{act.error}</FormMessage>}
      {!sent ? (
        <Button loading={act.busy} onClick={() => void act.run(async () => { await sendEmailVerification(); setSent(true); })}>
          Send code
        </Button>
      ) : (
        <form
          noValidate
          className="flex max-w-form items-end gap-2"
          onSubmit={(e) => {
            e.preventDefault();
            void act.run(async () => {
              await verifyEmail(code.trim());
              toast.success("Email verified");
              onVerified();
            });
          }}
        >
          <Field label="Code" className="flex-1" error={act.fields.code}>
            <Input inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={code} onChange={(e) => setCode(e.target.value)} />
          </Field>
          <Button type="submit" variant="primary" loading={act.busy}>
            Verify
          </Button>
        </form>
      )}
    </Section>
  );
}

function PasswordBlock({ hasPassword }: { hasPassword: boolean }) {
  const [current, setCurrent] = useState("");
  const [next, setNext] = useState("");
  const [confirm, setConfirm] = useState("");
  const act = useAction();
  const submit = (e: FormEvent) => {
    e.preventDefault();
    void act.run(async () => {
      await changePassword({ current_password: hasPassword ? current : undefined, password: next, password_confirmation: confirm });
      setCurrent("");
      setNext("");
      setConfirm("");
      toast.success("Password changed", { description: "Your other sessions were signed out." });
    });
  };
  return (
    <Section title={hasPassword ? "Password" : "Set a password"} description="At least 10 characters. Changing it signs out your other sessions.">
      <form onSubmit={submit} noValidate className="flex max-w-form flex-col gap-4">
        {act.error && <FormMessage>{act.error}</FormMessage>}
        {hasPassword && (
          <Field label="Current password" required error={act.fields.current_password}>
            <PasswordInput autoComplete="current-password" value={current} onChange={(e) => setCurrent(e.target.value)} />
          </Field>
        )}
        <Field label="New password" required error={act.fields.password}>
          <PasswordInput autoComplete="new-password" value={next} onChange={(e) => setNext(e.target.value)} />
        </Field>
        <Field label="Confirm new password" required error={act.fields.password_confirmation}>
          <PasswordInput autoComplete="new-password" value={confirm} onChange={(e) => setConfirm(e.target.value)} />
        </Field>
        <div>
          <Button type="submit" variant="primary" loading={act.busy}>
            {hasPassword ? "Change password" : "Set password"}
          </Button>
        </div>
      </form>
    </Section>
  );
}

function TwoFactorBlock({ enabled, required, hasPassword, onChanged }: { enabled: boolean; required: boolean; hasPassword: boolean; onChanged: () => void }) {
  const [setup, setSetup] = useState(false);
  const [password, setPassword] = useState("");
  const [codes, setCodes] = useState<string[] | null>(null);
  const [confirmOff, setConfirmOff] = useState(false);
  const act = useAction();
  return (
    <Section
      title="Two-factor authentication"
      description="A code from an authenticator app, as well as your password, every time you sign in."
      actions={<Badge tone={enabled ? "success" : "neutral"}>{enabled ? "On" : "Off"}</Badge>}
    >
      {!enabled ? (
        setup ? (
          <div className="max-w-form">
            <TwoFactorSetup hasPassword={hasPassword} onDone={() => { setSetup(false); onChanged(); }} />
          </div>
        ) : (
          <Button variant="primary" onClick={() => setSetup(true)}>
            Turn on two-factor
          </Button>
        )
      ) : (
        <div className="flex max-w-form flex-col gap-4">
          {act.error && <FormMessage>{act.error}</FormMessage>}
          {required && <FormMessage tone="info">Your role requires two-factor authentication, so it can’t be turned off.</FormMessage>}
          {hasPassword && (
            <Field label="Your password" helper="Needed for new recovery codes or turning two-factor off." error={act.fields.password}>
              <PasswordInput autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} />
            </Field>
          )}
          <div className="flex flex-wrap gap-2">
            <Button loading={act.busy} onClick={() => void act.run(async () => { setCodes((await newRecoveryCodes(hasPassword ? password : undefined)).recovery_codes); setPassword(""); })}>
              New recovery codes
            </Button>
            {!required && (
              <Button variant="ghost" onClick={() => setConfirmOff(true)}>
                Turn off
              </Button>
            )}
          </div>
          {codes && (
            <div role="status">
              <p className="text-body-sm text-text-secondary">Save these codes somewhere safe. Each works once. Your old codes no longer work.</p>
              <ul className="mt-2 grid grid-cols-2 gap-1 rounded-md bg-subtle p-3 font-mono text-body-sm text-text-primary">
                {codes.map((c) => (
                  <li key={c}>{c}</li>
                ))}
              </ul>
            </div>
          )}
          <ConfirmDialog
            open={confirmOff}
            onOpenChange={setConfirmOff}
            title="Turn off two-factor?"
            body="Anyone with your password could then sign in as you."
            confirmLabel="Turn off"
            destructive
            loading={act.busy}
            onConfirm={() =>
              void act.run(async () => {
                await disableTwoFactor(hasPassword ? password : undefined);
                setConfirmOff(false);
                toast.success("Two-factor turned off");
                onChanged();
              }).then((ok) => !ok && setConfirmOff(false))
            }
          />
        </div>
      )}
    </Section>
  );
}

function SessionsBlock() {
  const sessions = useQuery("settings.sessions", listSessions);
  const act = useAction();
  return (
    <Section
      title="Where you’re signed in"
      description="Sessions end after 8 hours without activity, and always after 30 days."
      actions={
        <Button
          size="sm"
          loading={act.busy}
          onClick={() => void act.run(async () => {
            const r = await revokeOtherSessions();
            toast.success(r.sessions_ended === 1 ? "1 other session signed out" : `${r.sessions_ended} other sessions signed out`);
            sessions.retry();
          })}
        >
          Sign out other sessions
        </Button>
      }
    >
      {act.error && <FormMessage>{act.error}</FormMessage>}
      <QueryView query={sessions} thing="sessions">
        {(s) => (
          <ul className="divide-y divide-divider">
            {s.data.map((x) => (
              <li key={x.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
                <div className="min-w-0">
                  <p className="flex items-center gap-2 truncate text-body font-medium text-text-primary">
                    {describeAgent(x.user_agent)}
                    {x.current && <Badge tone="success">This device</Badge>}
                  </p>
                  <p className="text-body-sm text-text-secondary">
                    {x.ip_address ?? "Unknown IP"} · signed in {formatDateTime(x.signed_in_at)} · active {formatRelative(x.last_active_at)}
                  </p>
                </div>
                {!x.current && (
                  <Button size="sm" variant="ghost" onClick={() => void revokeSession(x.id).then(() => { toast.success("Session signed out"); sessions.retry(); }, (e) => toast.error(formError(e) ?? "Couldn’t sign out session"))}>
                    Sign out
                  </Button>
                )}
              </li>
            ))}
          </ul>
        )}
      </QueryView>
    </Section>
  );
}

function describeAgent(ua: string | null): string {
  if (!ua) return "Unknown device";
  const browser = /Edg\//.test(ua) ? "Edge" : /Chrome\//.test(ua) ? "Chrome" : /Firefox\//.test(ua) ? "Firefox" : /Safari\//.test(ua) ? "Safari" : "Browser";
  const os = /Windows/.test(ua) ? "Windows" : /Android/.test(ua) ? "Android" : /iPhone|iPad/.test(ua) ? "iOS" : /Mac OS X/.test(ua) ? "macOS" : /Linux/.test(ua) ? "Linux" : "";
  return os ? `${browser} on ${os}` : browser;
}
