"use client";

import { Copy, KeyRound, Trash2 } from "lucide-react";
import { useState, type FormEvent } from "react";
import { FormMessage } from "@/components/auth/auth-shell";
import { formError } from "@/components/auth/errors";
import { Button, IconButton } from "@/components/ui/button";
import { Modal } from "@/components/ui/dialog";
import { Field, Input } from "@/components/ui/field";
import { MultiSelect, Select } from "@/components/ui/select";
import { EmptyState } from "@/components/ui/states";
import { toast } from "@/components/ui/toast";
import { formatDate, formatRelative } from "@/lib/format";
import { useQuery } from "@/lib/hooks";
import { createApiToken, listApiTokens, revokeApiToken } from "@/lib/live/account";
import { session } from "@/lib/live/session";
import { QueryView, Section, useAction } from "./shared";

const EXPIRY = [
  { value: "30", label: "30 days" },
  { value: "90", label: "90 days" },
  { value: "180", label: "180 days" },
  { value: "365", label: "1 year" },
];

export function ApiTokensSection() {
  const tokens = useQuery("settings.api-tokens", listApiTokens);
  const [open, setOpen] = useState(false);
  return (
    <Section
      title="API tokens"
      description="For connecting n8n, Zapier or your own scripts. A token can never do more than you can."
      actions={
        <Button variant="primary" icon={<KeyRound aria-hidden />} onClick={() => setOpen(true)}>
          Create token
        </Button>
      }
    >
      <QueryView query={tokens} thing="API tokens">
        {(t) =>
          t.data.length === 0 ? (
            <EmptyState compact icon={KeyRound} title="No API tokens" description="Create one to let another tool work with your NEXORA data." />
          ) : (
            <ul className="divide-y divide-divider">
              {t.data.map((tok) => (
                <li key={tok.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
                  <div className="min-w-0">
                    <p className="truncate text-body font-medium text-text-primary">{tok.name}</p>
                    <p className="text-body-sm text-text-secondary">
                      {tok.abilities.length} {tok.abilities.length === 1 ? "permission" : "permissions"} · {tok.last_used_at ? `used ${formatRelative(tok.last_used_at)}` : "never used"} ·{" "}
                      {tok.expires_at ? `expires ${formatDate(tok.expires_at)}` : "no expiry"}
                    </p>
                  </div>
                  <IconButton
                    size="icon-sm"
                    variant="ghost"
                    label={`Revoke ${tok.name}`}
                    icon={<Trash2 aria-hidden />}
                    onClick={() => void revokeApiToken(tok.id).then(() => { toast.success(`${tok.name} revoked`); tokens.retry(); }, (e) => toast.error(formError(e) ?? "Couldn’t revoke token"))}
                  />
                </li>
              ))}
            </ul>
          )
        }
      </QueryView>
      {open && <CreateTokenModal onClose={() => setOpen(false)} onCreated={tokens.retry} />}
    </Section>
  );
}

function CreateTokenModal({ onClose, onCreated }: { onClose: () => void; onCreated: () => void }) {
  const mine = (session()?.permissions ?? []).map((p) => ({ value: p, label: p }));
  const [name, setName] = useState("");
  const [abilities, setAbilities] = useState<string[]>([]);
  const [days, setDays] = useState("90");
  const [plain, setPlain] = useState<string | null>(null);
  const act = useAction();

  const submit = (e: FormEvent) => {
    e.preventDefault();
    void act.run(async () => {
      const r = await createApiToken({ name: name.trim(), abilities, expires_in_days: Number(days) });
      setPlain(r.token);
      onCreated();
    });
  };

  if (plain) {
    return (
      <Modal open onOpenChange={(o) => !o && onClose()} title="Copy your token now" description="This is the only time it’s shown. Store it in your tool’s credentials." size="sm" footer={<Button variant="primary" onClick={onClose}>Done</Button>}>
        <div className="flex items-center gap-2">
          <code className="min-w-0 flex-1 break-all rounded-md bg-subtle p-3 font-mono text-body-sm text-text-primary">{plain}</code>
          <IconButton label="Copy token" icon={<Copy aria-hidden />} onClick={() => void navigator.clipboard.writeText(plain).then(() => toast.success("Token copied"))} />
        </div>
      </Modal>
    );
  }
  return (
    <Modal
      open
      onOpenChange={(o) => !o && onClose()}
      title="Create API token"
      size="sm"
      footer={
        <>
          <Button onClick={onClose}>Cancel</Button>
          <Button variant="primary" type="submit" form="token-form" loading={act.busy} disabled={!name.trim() || abilities.length === 0}>
            Create token
          </Button>
        </>
      }
    >
      <form id="token-form" onSubmit={submit} noValidate className="flex flex-col gap-4">
        {act.error && <FormMessage>{act.error}</FormMessage>}
        <Field label="Name" required helper="e.g. n8n production" error={act.fields.name}>
          <Input value={name} onChange={(e) => setName(e.target.value)} maxLength={80} />
        </Field>
        <Field label="Permissions" required error={act.fields.abilities}>
          <MultiSelect values={abilities} onChange={setAbilities} options={mine} placeholder="Choose what it can do" />
        </Field>
        <Field label="Expires after" error={act.fields.expires_in_days}>
          <Select value={days} options={EXPIRY} onChange={setDays} />
        </Field>
      </form>
    </Modal>
  );
}
