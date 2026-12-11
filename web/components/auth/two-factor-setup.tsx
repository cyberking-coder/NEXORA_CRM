"use client";

import { Copy, Download } from "lucide-react";
import { useState, type FormEvent } from "react";
import { Button } from "@/components/ui/button";
import { Field, Input } from "@/components/ui/field";
import { toast } from "@/components/ui/toast";
import { confirmTwoFactor, startTwoFactor } from "@/lib/live/account";
import { FormMessage } from "./auth-shell";
import { fieldErrors, formError } from "./errors";
import { PasswordInput } from "./password-input";

type Step = { step: "password" } | { step: "scan"; secret: string; qr: string } | { step: "codes"; codes: string[] };

/**
 * Turning on two-factor authentication: confirm the password, scan the QR code, enter a code,
 * save the recovery codes. Used by the mandatory set-up screen and Settings → Security.
 */
export function TwoFactorSetup({ hasPassword, onDone }: { hasPassword: boolean; onDone: () => void }) {
  const [state, setState] = useState<Step>({ step: "password" });
  const [password, setPassword] = useState("");
  const [code, setCode] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function run(action: () => Promise<void>) {
    setBusy(true);
    setError(null);
    try {
      await action();
    } catch (err) {
      setError(Object.values(fieldErrors(err))[0] ?? formError(err));
    } finally {
      setBusy(false);
    }
  }

  const begin = (e: FormEvent) => {
    e.preventDefault();
    void run(async () => {
      const r = await startTwoFactor(hasPassword ? password : undefined);
      // The SVG comes from our API; shown as an image so it can't run anything.
      setState({ step: "scan", secret: r.secret, qr: `data:image/svg+xml;base64,${btoa(r.qr_svg)}` });
    });
  };
  const confirm = (e: FormEvent) => {
    e.preventDefault();
    void run(async () => {
      const r = await confirmTwoFactor(code.trim());
      setState({ step: "codes", codes: r.recovery_codes });
    });
  };

  if (state.step === "password") {
    return (
      <form onSubmit={begin} noValidate className="flex flex-col gap-4">
        {error && <FormMessage>{error}</FormMessage>}
        {hasPassword && (
          <Field label="Your password" helper="Confirm it’s you before changing sign-in security." required>
            <PasswordInput autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} required />
          </Field>
        )}
        <Button type="submit" variant="primary" loading={busy} className="self-start">
          Set up authenticator app
        </Button>
      </form>
    );
  }

  if (state.step === "scan") {
    return (
      <form onSubmit={confirm} noValidate className="flex flex-col gap-4">
        {error && <FormMessage>{error}</FormMessage>}
        <ol className="flex list-decimal flex-col gap-1 pl-5 text-body-sm text-text-secondary">
          <li>Open an authenticator app such as Google Authenticator, Microsoft Authenticator or 1Password.</li>
          <li>Scan this QR code, or enter the key below.</li>
          <li>Type the 6-digit code the app shows.</li>
        </ol>
        {/* eslint-disable-next-line @next/next/no-img-element -- data URL, nothing to optimise */}
        <img src={state.qr} alt="QR code to add NEXORA to your authenticator app" width={192} height={192} className="rounded-md border border-border bg-white p-2" />
        <p className="text-body-sm text-text-secondary">
          Key: <code className="break-all rounded-sm bg-subtle px-1 font-medium text-text-primary">{state.secret}</code>
        </p>
        <Field label="6-digit code" required>
          <Input inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={code} onChange={(e) => setCode(e.target.value)} required />
        </Field>
        <Button type="submit" variant="primary" loading={busy} className="self-start">
          Turn on two-factor
        </Button>
      </form>
    );
  }

  const text = state.codes.join("\n");
  return (
    <div className="flex flex-col gap-4">
      <FormMessage tone="success">Two-factor authentication is on.</FormMessage>
      <p className="text-body-sm text-text-secondary">
        Save these recovery codes somewhere safe. Each one works once if you lose your phone. They won’t be shown again.
      </p>
      <ul className="grid grid-cols-2 gap-2 rounded-md bg-subtle p-4 font-medium text-text-primary" aria-label="Recovery codes">
        {state.codes.map((c) => (
          <li key={c} className="text-body tabular-nums">
            {c}
          </li>
        ))}
      </ul>
      <div className="flex flex-wrap gap-2">
        <Button
          variant="secondary"
          icon={<Copy aria-hidden />}
          onClick={() => {
            void navigator.clipboard.writeText(text).then(() => toast.success("Recovery codes copied"));
          }}
        >
          Copy
        </Button>
        <Button variant="secondary" asChild>
          <a href={`data:text/plain;charset=utf-8,${encodeURIComponent(`NEXORA recovery codes\n\n${text}\n`)}`} download="nexora-recovery-codes.txt">
            <Download aria-hidden />
            Download
          </a>
        </Button>
        <Button onClick={onDone}>I’ve saved them</Button>
      </div>
    </div>
  );
}
