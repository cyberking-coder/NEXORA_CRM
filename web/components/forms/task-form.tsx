"use client";

import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { contactOptions, createTask, currentUser, teamMembers } from "@/lib/api";
import { formatDate } from "@/lib/format";
import { focusFirstError, fromDateInput, toDateInput, useForm, type Errors } from "@/lib/form";
import { Field, Input } from "@/components/ui/field";
import { Select } from "@/components/ui/select";
import { toast } from "@/components/ui/toast";
import { FieldPair, FormModal } from "./form-modal";

interface Values extends Record<string, unknown> {
  title: string;
  dueDate: string;
  contactId: string;
  assigneeId: string;
}
const validate = (v: Values): Errors<Values> => {
  const e: Errors<Values> = {};
  if (!v.title.trim()) e.title = "Required. Describe the task.";
  if (!v.dueDate) e.dueDate = "Required. Choose a due date.";
  return e;
};

export function NewTaskModal({ open, onOpenChange, defaults }: { open: boolean; onOpenChange: (o: boolean) => void; defaults?: { contactId?: string } }) {
  const initial = useMemo<Values>(() => ({ title: "", dueDate: toDateInput(Date.now()), contactId: defaults?.contactId ?? "", assigneeId: currentUser().id }), [defaults?.contactId]);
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
      await createTask({ title: form.values.title.trim(), dueAt: fromDateInput(form.values.dueDate), contactId: form.values.contactId || null, assigneeId: form.values.assigneeId });
      toast.success("Task added", { description: form.values.title.trim() });
      close(false);
    } catch (err) {
      console.error(err);
      toast.error("Couldn’t save the task", { description: "Your details are still in the form.", onRetry: submit });
    } finally {
      setSubmitting(false);
    }
  };
  return (
    <FormModal open={open} onOpenChange={close} title="Add task" dirty={form.dirty} submitLabel="Add task" submitting={submitting} onSubmit={submit} formId="new-task">
      <div ref={ref} className="flex flex-col gap-4">
        <Field label="Task" required error={form.errors.title}>
          <Input {...form.bind("title")} placeholder="e.g. Call back about the quotation" />
        </Field>
        <FieldPair>
          <Field label="Due date" required error={form.errors.dueDate} helper={form.values.dueDate ? formatDate(fromDateInput(form.values.dueDate)) : undefined}>
            <Input type="date" {...form.bind("dueDate")} />
          </Field>
          <Field label="Assignee">
            <Select value={form.values.assigneeId} onChange={(v) => form.set("assigneeId", v)} options={teamMembers().map((m) => ({ value: m.id, label: m.name }))} />
          </Field>
        </FieldPair>
        <Field label="Related contact" helper="Optional">
          <Select value={form.values.contactId || null} onChange={(v) => form.set("contactId", v)} placeholder="Search contacts" options={contacts} />
        </Field>
      </div>
    </FormModal>
  );
}
