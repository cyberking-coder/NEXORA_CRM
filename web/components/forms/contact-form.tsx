"use client";

import { useRouter } from "next/navigation";
import { useCallback, useMemo, useRef, useState } from "react";
import { ApiError, companyOptions, createContact, currentUser, teamMembers, type NewContactInput } from "@/lib/api";
import { formatPhone } from "@/lib/format";
import { focusFirstError, isEmail, isIndianMobile, useForm, type Errors } from "@/lib/form";
import { CONTACT_STATUSES, LEAD_SOURCES, type ContactStatus, type LeadSource } from "@/lib/types";
import { ErrorSummary, Field, Input } from "@/components/ui/field";
import { Select } from "@/components/ui/select";
import { toast } from "@/components/ui/toast";
import { FieldPair, FormModal, FormSection } from "./form-modal";

type Values = Omit<NewContactInput, "companyId"> & { companyId: string };

const validate = (v: Values): Errors<Values> => {
  const e: Errors<Values> = {};
  if (!v.firstName.trim()) e.firstName = "Required. Enter a first name.";
  if (!v.email.trim()) e.email = "Required. Enter an email address.";
  else if (!isEmail(v.email)) e.email = "Enter an email like name@company.in.";
  if (v.phone.trim() && !isIndianMobile(v.phone)) e.phone = "Enter a 10-digit mobile number.";
  return e;
};

export function NewContactModal({ open, onOpenChange }: { open: boolean; onOpenChange: (o: boolean) => void }) {
  const router = useRouter();
  const initial = useMemo<Values>(
    () => ({ firstName: "", lastName: "", email: "", phone: "", companyId: "", jobTitle: "", city: "", leadSource: "Website", ownerId: currentUser().id, status: "New" }),
    [],
  );
  const form = useForm<Values>(initial, useCallback(validate, []));
  const [submitting, setSubmitting] = useState(false);
  const [serverError, setServerError] = useState<string | null>(null);
  const ref = useRef<HTMLDivElement>(null);

  const close = (o: boolean) => {
    onOpenChange(o);
    if (!o) {
      form.reset();
      setServerError(null);
    }
  };

  const submit = async () => {
    if (!form.submit()) {
      focusFirstError(ref.current);
      return;
    }
    setSubmitting(true);
    setServerError(null);
    try {
      const c = await createContact({ ...form.values, companyId: form.values.companyId || null });
      toast.success("Contact created", { description: c.name });
      close(false);
      router.push(`/contacts/${c.id}`);
    } catch (err) {
      console.error(err);
      // Keep the user's input; surface the reason.
      if (err instanceof ApiError && err.code === "validation") setServerError(err.message);
      else toast.error("Couldn’t save the contact", { description: "Your details are still in the form.", onRetry: submit });
    } finally {
      setSubmitting(false);
    }
  };

  const summary = form.submitted
    ? (Object.entries(form.allErrors) as [keyof Values, string][]).map(([field, message]) => ({ field: String(field), message }))
    : [];

  return (
    <FormModal open={open} onOpenChange={close} title="New contact" size="lg" dirty={form.dirty} submitLabel="Create contact" submitting={submitting} onSubmit={submit} formId="new-contact">
      <div ref={ref} className="flex flex-col gap-6">
        {summary.length > 1 && <ErrorSummary errors={summary} />}
        {serverError && <ErrorSummary title="Couldn’t create the contact" errors={[{ field: "server", message: serverError }]} />}
        <FormSection title="Person">
          <FieldPair>
            <Field label="First name" required error={form.errors.firstName}>
              <Input autoComplete="given-name" {...form.bind("firstName")} />
            </Field>
            <Field label="Last name">
              <Input autoComplete="family-name" {...form.bind("lastName")} />
            </Field>
          </FieldPair>
          <Field label="Email" required error={form.errors.email}>
            <Input type="email" autoComplete="email" inputMode="email" {...form.bind("email")} />
          </Field>
          <Field label="Mobile" error={form.errors.phone} helper={form.values.phone && !form.errors.phone ? formatPhone(form.values.phone) : "10-digit Indian mobile number"}>
            <Input prefix="+91" type="tel" autoComplete="tel-national" inputMode="tel" {...form.bind("phone")} />
          </Field>
        </FormSection>
        <FormSection title="Work">
          <Field label="Company">
            <Select value={form.values.companyId || null} onChange={(v) => form.set("companyId", v)} placeholder="Select a company" options={companyOptions().map((c) => ({ value: c.id, label: c.name }))} />
          </Field>
          <FieldPair>
            <Field label="Job title">
              <Input autoComplete="organization-title" {...form.bind("jobTitle")} />
            </Field>
            <Field label="City">
              <Input autoComplete="address-level2" {...form.bind("city")} />
            </Field>
          </FieldPair>
        </FormSection>
        <FormSection title="Sales">
          <FieldPair>
            <Field label="Lead source" required>
              <Select<LeadSource> value={form.values.leadSource} onChange={(v) => form.set("leadSource", v)} options={LEAD_SOURCES.map((s) => ({ value: s, label: s }))} />
            </Field>
            <Field label="Status" required>
              <Select<ContactStatus> value={form.values.status} onChange={(v) => form.set("status", v)} options={CONTACT_STATUSES.map((s) => ({ value: s, label: s }))} />
            </Field>
          </FieldPair>
          <Field label="Owner" required>
            <Select value={form.values.ownerId} onChange={(v) => form.set("ownerId", v)} options={teamMembers().map((m) => ({ value: m.id, label: m.name }))} />
          </Field>
        </FormSection>
      </div>
    </FormModal>
  );
}
