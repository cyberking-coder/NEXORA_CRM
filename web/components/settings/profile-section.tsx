"use client";

import { useState, type FormEvent } from "react";
import { FormMessage } from "@/components/auth/auth-shell";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Field, Input } from "@/components/ui/field";
import { toast } from "@/components/ui/toast";
import { switchTenant, updateProfile } from "@/lib/live/account";
import { loadSession, session } from "@/lib/live/session";
import { Section, useAction } from "./shared";

export function ProfileSection() {
  const me = session()!;
  const [name, setName] = useState(me.user.name);
  const [phone, setPhone] = useState(me.user.phone ?? "");
  const save = useAction();
  const sw = useAction();

  const submit = (e: FormEvent) => {
    e.preventDefault();
    void save.run(async () => {
      await updateProfile({ name: name.trim(), phone: phone.trim() || null });
      await loadSession();
      toast.success("Profile saved");
    });
  };

  return (
    <div className="flex flex-col gap-6">
      <Section title="Your profile" description="How your name appears to your team and on records you own.">
        <form onSubmit={submit} noValidate className="flex max-w-form flex-col gap-4">
          {save.error && <FormMessage>{save.error}</FormMessage>}
          <Field label="Full name" required error={save.fields.name}>
            <Input autoComplete="name" value={name} onChange={(e) => setName(e.target.value)} required />
          </Field>
          <Field label="Email" helper="Your sign-in email. Contact your Owner to change it.">
            <Input type="email" value={me.user.email} readOnly />
          </Field>
          <Field label="Mobile number" error={save.fields.phone}>
            <Input type="tel" autoComplete="tel" prefix="+91" value={phone} onChange={(e) => setPhone(e.target.value)} />
          </Field>
          <div>
            <Button type="submit" variant="primary" loading={save.busy}>
              Save profile
            </Button>
          </div>
        </form>
      </Section>

      {me.tenants.length > 1 && (
        <Section title="Your businesses" description="You belong to more than one business. Switch to work in another.">
          {sw.error && <FormMessage>{sw.error}</FormMessage>}
          <ul className="divide-y divide-divider">
            {me.tenants.map((t) => (
              <li key={t.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
                <div className="min-w-0">
                  <p className="truncate text-body font-medium text-text-primary">{t.name}</p>
                  <p className="text-body-sm text-text-secondary">{t.role ?? "No role"}</p>
                </div>
                {t.current ? (
                  <Badge tone="success">Current</Badge>
                ) : (
                  <Button
                    size="sm"
                    disabled={t.status === "suspended" || t.status === "cancelled"}
                    loading={sw.busy}
                    onClick={() => void sw.run(async () => {
                      await switchTenant(t.id);
                      window.location.assign("/");
                    })}
                  >
                    {t.status === "suspended" || t.status === "cancelled" ? `Business ${t.status}` : "Switch"}
                  </Button>
                )}
              </li>
            ))}
          </ul>
        </Section>
      )}
    </div>
  );
}
