"use client";

import { useState, type FormEvent } from "react";
import { FormMessage } from "@/components/auth/auth-shell";
import { Button } from "@/components/ui/button";
import { Field, Input } from "@/components/ui/field";
import { ProgressBar } from "@/components/ui/progress";
import { toast } from "@/components/ui/toast";
import { can } from "@/lib/can";
import { formatCount, formatDate } from "@/lib/format";
import { useQuery } from "@/lib/hooks";
import { getTenant, getUsage, updateTenant, type MeTenant } from "@/lib/live/account";
import { loadSession } from "@/lib/live/session";
import { QueryView, Section, useAction } from "./shared";

const USAGE_LABELS: Record<string, string> = { users: "Users", contacts: "Contacts", storage_mb: "Storage (MB)", automations: "Automations", api_tokens: "API tokens" };

export function CompanySection() {
  const tenant = useQuery("settings.tenant", getTenant);
  const usage = useQuery("settings.usage", getUsage);
  return (
    <div className="flex flex-col gap-6">
      <Section title="Business details" description="Shown on invoices and used for GST. The state code comes from your GSTIN.">
        <QueryView query={tenant} thing="business details">
          {(t) => <CompanyForm tenant={t} />}
        </QueryView>
      </Section>
      <Section title="Plan and usage">
        <QueryView query={usage} thing="plan usage">
          {(u) => (
            <div className="flex flex-col gap-4">
              <p className="text-body-sm text-text-secondary">
                {u.plan.name} plan{u.status === "trial" && u.trial_ends_at ? ` · trial ends ${formatDate(u.trial_ends_at)}` : ""}
              </p>
              <dl className="grid gap-4 sm:grid-cols-2">
                {Object.entries(u.usage).map(([key, { used, limit }]) => (
                  <div key={key} className="flex flex-col gap-1">
                    <dt className="text-body-sm font-medium text-text-primary">{USAGE_LABELS[key] ?? key}</dt>
                    <dd className="text-body-sm text-text-secondary">
                      {formatCount(used)} of {limit === null ? "unlimited" : formatCount(limit)}
                      {limit !== null && <ProgressBar className="mt-1" value={used} max={limit} label={`${USAGE_LABELS[key] ?? key} used`} />}
                    </dd>
                  </div>
                ))}
              </dl>
            </div>
          )}
        </QueryView>
      </Section>
    </div>
  );
}

function CompanyForm({ tenant }: { tenant: MeTenant }) {
  const editable = can("tenant.manage");
  const [form, setForm] = useState({
    name: tenant.name,
    legal_name: tenant.legal_name ?? "",
    gstin: tenant.gstin ?? "",
    line1: tenant.billing_address?.line1 ?? "",
    line2: tenant.billing_address?.line2 ?? "",
    city: tenant.billing_address?.city ?? "",
    state: tenant.billing_address?.state ?? "",
    pincode: tenant.billing_address?.pincode ?? "",
  });
  const [lock, setLock] = useState(tenant.lock_version);
  const save = useAction();
  const set = (k: keyof typeof form) => (e: { target: { value: string } }) => setForm((f) => ({ ...f, [k]: e.target.value }));

  const submit = (e: FormEvent) => {
    e.preventDefault();
    void save.run(async () => {
      const t = await updateTenant({
        name: form.name.trim(),
        legal_name: form.legal_name.trim() || null,
        gstin: form.gstin.trim().toUpperCase() || null,
        billing_address: { line1: form.line1 || null, line2: form.line2 || null, city: form.city || null, state: form.state || null, pincode: form.pincode || null },
        lock_version: lock,
      });
      setLock(t.lock_version);
      await loadSession();
      toast.success("Business details saved");
    });
  };

  return (
    <form onSubmit={submit} noValidate className="flex max-w-form flex-col gap-4">
      {save.error && <FormMessage>{save.error}</FormMessage>}
      {!editable && <FormMessage tone="info">Only an Owner or Admin can change business details.</FormMessage>}
      <fieldset disabled={!editable} className="flex flex-col gap-4">
        <Field label="Business name" required error={save.fields.name}>
          <Input value={form.name} onChange={set("name")} required />
        </Field>
        <Field label="Legal name" helper="As registered for GST, if different." error={save.fields.legal_name}>
          <Input value={form.legal_name} onChange={set("legal_name")} />
        </Field>
        <Field label="GSTIN" helper={tenant.state_code ? `State code ${tenant.state_code}` : "15 characters, e.g. 27AAPFU0939F1ZV"} error={save.fields.gstin}>
          <Input value={form.gstin} onChange={set("gstin")} maxLength={15} autoCapitalize="characters" spellCheck={false} />
        </Field>
        <Field label="Address line 1" error={save.fields["billing_address.line1"]}>
          <Input autoComplete="address-line1" value={form.line1} onChange={set("line1")} />
        </Field>
        <Field label="Address line 2" error={save.fields["billing_address.line2"]}>
          <Input autoComplete="address-line2" value={form.line2} onChange={set("line2")} />
        </Field>
        <div className="grid gap-4 sm:grid-cols-3">
          <Field label="City" error={save.fields["billing_address.city"]}>
            <Input autoComplete="address-level2" value={form.city} onChange={set("city")} />
          </Field>
          <Field label="State" error={save.fields["billing_address.state"]}>
            <Input autoComplete="address-level1" value={form.state} onChange={set("state")} />
          </Field>
          <Field label="PIN code" error={save.fields["billing_address.pincode"]}>
            <Input autoComplete="postal-code" inputMode="numeric" maxLength={6} value={form.pincode} onChange={set("pincode")} />
          </Field>
        </div>
        {editable && (
          <div>
            <Button type="submit" variant="primary" loading={save.busy}>
              Save details
            </Button>
          </div>
        )}
      </fieldset>
    </form>
  );
}
