"use client";

import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { contactOptions, createDeal, currentUser, teamMembers } from "@/lib/api";
import { formatDate, formatINR } from "@/lib/format";
import { focusFirstError, fromDateInput, parseAmount, toDateInput, useForm, type Errors } from "@/lib/form";
import { DEAL_STAGE_LABEL, DEAL_STAGES, PIPELINES, PRIORITIES, type DealStage, type Pipeline, type Priority } from "@/lib/types";
import { Field, Input } from "@/components/ui/field";
import { Select } from "@/components/ui/select";
import { toast } from "@/components/ui/toast";
import { FieldPair, FormModal } from "./form-modal";

interface Values extends Record<string, unknown> {
  name: string;
  contactId: string;
  value: string;
  stage: DealStage;
  priority: Priority;
  closeDate: string;
  ownerId: string;
  pipeline: Pipeline;
}

const validate = (v: Values): Errors<Values> => {
  const e: Errors<Values> = {};
  if (!v.name.trim()) e.name = "Required. Enter a deal name.";
  if (!v.contactId) e.contactId = "Required. Choose a contact.";
  const amount = parseAmount(v.value);
  if (!v.value.trim()) e.value = "Required. Enter the deal value.";
  else if (!Number.isFinite(amount) || amount <= 0) e.value = "Enter an amount greater than zero.";
  if (!v.closeDate) e.closeDate = "Required. Choose an expected close date.";
  return e;
};

export interface DealDefaults {
  stage?: DealStage;
  contactId?: string;
  pipeline?: Pipeline;
}

export function NewDealModal({ open, onOpenChange, defaults }: { open: boolean; onOpenChange: (o: boolean) => void; defaults?: DealDefaults }) {
  const initial = useMemo<Values>(
    () => ({
      name: "",
      contactId: defaults?.contactId ?? "",
      value: "",
      stage: defaults?.stage ?? "new",
      priority: "Medium",
      closeDate: toDateInput(Date.now() + 30 * 86_400_000),
      ownerId: currentUser().id,
      pipeline: defaults?.pipeline ?? "Sales",
    }),
    [defaults?.contactId, defaults?.stage, defaults?.pipeline],
  );
  const form = useForm<Values>(initial, useCallback(validate, []));
  const [submitting, setSubmitting] = useState(false);
  // Start from the latest defaults every time the modal opens.
  useEffect(() => {
    if (open) form.reset(initial);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open]);
  const ref = useRef<HTMLDivElement>(null);
  const contacts = useMemo(() => (open ? contactOptions().map((c) => ({ value: c.id, label: c.name, description: c.companyName ?? undefined })) : []), [open]);

  const close = (o: boolean) => {
    onOpenChange(o);
    if (!o) form.reset(initial);
  };
  const submit = async () => {
    if (!form.submit()) {
      focusFirstError(ref.current);
      return;
    }
    setSubmitting(true);
    try {
      const d = await createDeal({ ...form.values, value: parseAmount(form.values.value), closeDate: fromDateInput(form.values.closeDate) });
      toast.success("Deal created", { description: `${d.name} · ${DEAL_STAGE_LABEL[d.stage]}` });
      close(false);
    } catch (err) {
      console.error(err);
      toast.error("Couldn’t save the deal", { description: "Your details are still in the form.", onRetry: submit });
    } finally {
      setSubmitting(false);
    }
  };
  const amount = parseAmount(form.values.value);

  return (
    <FormModal open={open} onOpenChange={close} title="New deal" dirty={form.dirty} submitLabel="Create deal" submitting={submitting} onSubmit={submit} formId="new-deal">
      <div ref={ref} className="flex flex-col gap-4">
        <Field label="Deal name" required error={form.errors.name}>
          <Input {...form.bind("name")} placeholder="e.g. Office fit-out · Pune" />
        </Field>
        <Field label="Contact" required error={form.errors.contactId}>
          <Select value={form.values.contactId || null} onChange={(v) => form.set("contactId", v)} onBlur={() => form.blur("contactId")} placeholder="Search contacts" options={contacts} />
        </Field>
        <FieldPair>
          <Field label="Value" required error={form.errors.value} helper={Number.isFinite(amount) && amount > 0 ? formatINR(amount) : undefined}>
            <Input prefix="₹" inputMode="decimal" {...form.bind("value")} />
          </Field>
          <Field label="Expected close date" required error={form.errors.closeDate} helper={form.values.closeDate ? formatDate(fromDateInput(form.values.closeDate)) : undefined}>
            <Input type="date" {...form.bind("closeDate")} />
          </Field>
        </FieldPair>
        <FieldPair>
          <Field label="Stage">
            <Select<DealStage> value={form.values.stage} onChange={(v) => form.set("stage", v)} options={DEAL_STAGES.filter((s) => s !== "lost").map((s) => ({ value: s, label: DEAL_STAGE_LABEL[s] }))} />
          </Field>
          <Field label="Priority">
            <Select<Priority> value={form.values.priority} onChange={(v) => form.set("priority", v)} options={PRIORITIES.map((p) => ({ value: p, label: p }))} />
          </Field>
        </FieldPair>
        <FieldPair>
          <Field label="Owner">
            <Select value={form.values.ownerId} onChange={(v) => form.set("ownerId", v)} options={teamMembers().filter((m) => m.role !== "Accountant").map((m) => ({ value: m.id, label: m.name }))} />
          </Field>
          <Field label="Pipeline">
            <Select<Pipeline> value={form.values.pipeline} onChange={(v) => form.set("pipeline", v)} options={PIPELINES.map((p) => ({ value: p, label: p }))} />
          </Field>
        </FieldPair>
      </div>
    </FormModal>
  );
}
