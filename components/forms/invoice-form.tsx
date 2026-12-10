"use client";

import { Plus, Trash2 } from "lucide-react";
import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { contactOptions, createInvoice } from "@/lib/api";
import { formatDate, formatINR } from "@/lib/format";
import { focusFirstError, fromDateInput, parseAmount, toDateInput, useForm, type Errors } from "@/lib/form";
import { invoiceTotals, type LineItem } from "@/lib/types";
import { Button, IconButton } from "@/components/ui/button";
import { ErrorSummary, Field, Input } from "@/components/ui/field";
import { Select } from "@/components/ui/select";
import { toast } from "@/components/ui/toast";
import { FieldPair, FormModal, FormSection } from "./form-modal";

interface ItemDraft {
  description: string;
  hsn: string;
  quantity: string;
  rate: string;
  gstRate: string;
}
interface Values {
  contactId: string;
  issueDate: string;
  dueDate: string;
  items: ItemDraft[];
}
const emptyItem = (): ItemDraft => ({ description: "", hsn: "", quantity: "1", rate: "", gstRate: "18" });
const GST_RATES = ["0", "5", "12", "18", "28"];

const validate = (v: Values): Errors<Values> => {
  const e: Errors<Values> = {};
  if (!v.contactId) e.contactId = "Required. Choose a customer.";
  if (!v.issueDate) e.issueDate = "Required. Choose an issue date.";
  if (!v.dueDate) e.dueDate = "Required. Choose a due date.";
  else if (v.issueDate && v.dueDate < v.issueDate) e.dueDate = "Due date can’t be before the issue date.";
  const bad = v.items.some((i) => !i.description.trim() || !(parseAmount(i.quantity) > 0) || !(parseAmount(i.rate) > 0));
  if (bad) e.items = "Each line needs a description, a quantity and a rate.";
  return e;
};

const toItems = (items: ItemDraft[]): LineItem[] =>
  items.map((i) => ({ description: i.description.trim(), hsn: i.hsn.trim(), quantity: parseAmount(i.quantity) || 0, rate: parseAmount(i.rate) || 0, gstRate: Number(i.gstRate) }));

export function NewInvoiceModal({ open, onOpenChange, defaults }: { open: boolean; onOpenChange: (o: boolean) => void; defaults?: { contactId?: string } }) {
  const initial = useMemo<Values>(
    () => ({ contactId: defaults?.contactId ?? "", issueDate: toDateInput(Date.now()), dueDate: toDateInput(Date.now() + 15 * 86_400_000), items: [emptyItem()] }),
    [defaults?.contactId],
  );
  const form = useForm<Values>(initial, useCallback(validate, []));
  const [submitting, setSubmitting] = useState<"draft" | "send" | null>(null);
  // Start from the latest defaults every time the modal opens.
  useEffect(() => {
    if (open) form.reset(initial);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open]);
  const ref = useRef<HTMLDivElement>(null);
  const contacts = useMemo(() => (open ? contactOptions().map((c) => ({ value: c.id, label: c.name, description: c.companyName ?? undefined })) : []), [open]);
  const totals = invoiceTotals({ items: toItems(form.values.items), intraState: true, paid: 0, status: "Draft" });

  const setItem = (index: number, patch: Partial<ItemDraft>) => form.set("items", form.values.items.map((it, i) => (i === index ? { ...it, ...patch } : it)));

  const close = (o: boolean) => {
    onOpenChange(o);
    if (!o) form.reset(initial);
  };
  const submit = async (send: boolean) => {
    if (!form.submit()) {
      focusFirstError(ref.current);
      return;
    }
    setSubmitting(send ? "send" : "draft");
    try {
      const inv = await createInvoice({ contactId: form.values.contactId, issueDate: fromDateInput(form.values.issueDate), dueDate: fromDateInput(form.values.dueDate), items: toItems(form.values.items), send });
      toast.success(send ? "Invoice created and sent" : "Draft invoice saved", { description: `${inv.number} · ${formatINR(inv.total, { paise: true })}` });
      close(false);
    } catch (err) {
      console.error(err);
      toast.error("Couldn’t save the invoice", { description: "Your details are still in the form.", onRetry: () => submit(send) });
    } finally {
      setSubmitting(null);
    }
  };
  const summary = form.submitted ? (Object.entries(form.allErrors) as [string, string][]).map(([field, message]) => ({ field, message })) : [];

  return (
    <FormModal
      open={open}
      onOpenChange={close}
      title="New invoice"
      description="GST is split into CGST and SGST for customers in Maharashtra, IGST otherwise."
      size="lg"
      dirty={form.dirty}
      submitLabel="Create and send"
      submitting={submitting === "send"}
      onSubmit={() => submit(true)}
      formId="new-invoice"
      secondaryAction={
        <Button variant="secondary" onClick={() => submit(false)} loading={submitting === "draft"} disabled={!!submitting}>
          Save draft
        </Button>
      }
    >
      <div ref={ref} className="flex flex-col gap-6">
        {summary.length > 1 && <ErrorSummary errors={summary} />}
        <FormSection title="Customer and dates">
          <Field label="Customer" required error={form.errors.contactId}>
            <Select value={form.values.contactId || null} onChange={(v) => form.set("contactId", v)} onBlur={() => form.blur("contactId")} placeholder="Search contacts" options={contacts} />
          </Field>
          <FieldPair>
            <Field label="Issue date" required error={form.errors.issueDate} helper={form.values.issueDate ? formatDate(fromDateInput(form.values.issueDate)) : undefined}>
              <Input type="date" value={form.values.issueDate} onChange={(e) => form.set("issueDate", e.target.value)} onBlur={() => form.blur("issueDate")} />
            </Field>
            <Field label="Due date" required error={form.errors.dueDate} helper={form.values.dueDate ? formatDate(fromDateInput(form.values.dueDate)) : undefined}>
              <Input type="date" value={form.values.dueDate} onChange={(e) => form.set("dueDate", e.target.value)} onBlur={() => form.blur("dueDate")} />
            </Field>
          </FieldPair>
        </FormSection>
        <FormSection title="Line items">
          <ol className="flex flex-col gap-4">
            {form.values.items.map((item, i) => (
              <li key={i} className="flex flex-col gap-3 rounded-md border border-border p-3">
                <div className="flex items-end gap-2">
                  <Field label={`Item ${i + 1} description`} className="flex-1">
                    <Input value={item.description} onChange={(e) => setItem(i, { description: e.target.value })} onBlur={() => form.blur("items")} invalid={!!form.errors.items && !item.description.trim()} />
                  </Field>
                  <IconButton label={`Remove item ${i + 1}`} icon={<Trash2 strokeWidth={1.5} aria-hidden="true" />} disabled={form.values.items.length === 1} onClick={() => form.set("items", form.values.items.filter((_, j) => j !== i))} />
                </div>
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                  <Field label="HSN/SAC">
                    <Input value={item.hsn} inputMode="numeric" onChange={(e) => setItem(i, { hsn: e.target.value })} />
                  </Field>
                  <Field label="Quantity">
                    <Input value={item.quantity} inputMode="decimal" className="text-right tabular" onChange={(e) => setItem(i, { quantity: e.target.value })} onBlur={() => form.blur("items")} />
                  </Field>
                  <Field label="Rate">
                    <Input prefix="₹" value={item.rate} inputMode="decimal" className="text-right tabular" onChange={(e) => setItem(i, { rate: e.target.value })} onBlur={() => form.blur("items")} invalid={!!form.errors.items && !(parseAmount(item.rate) > 0)} />
                  </Field>
                  <Field label="GST">
                    <Select value={item.gstRate} onChange={(v) => setItem(i, { gstRate: v })} options={GST_RATES.map((r) => ({ value: r, label: `${r}%` }))} />
                  </Field>
                </div>
              </li>
            ))}
          </ol>
          {form.errors.items && <p className="text-caption font-medium text-danger-fg">{form.errors.items}</p>}
          <Button variant="secondary" size="sm" className="self-start" icon={<Plus strokeWidth={1.5} aria-hidden="true" />} onClick={() => form.set("items", [...form.values.items, emptyItem()])}>
            Add line item
          </Button>
        </FormSection>
        <dl className="ml-auto grid w-full max-w-xs grid-cols-2 gap-y-1 text-body-sm tabular">
          <dt className="text-text-secondary">Taxable value</dt>
          <dd className="text-right">{formatINR(totals.taxable, { paise: true })}</dd>
          <dt className="text-text-secondary">GST</dt>
          <dd className="text-right">{formatINR(totals.cgst + totals.sgst + totals.igst, { paise: true })}</dd>
          <dt className="mt-1 border-t border-divider pt-2 font-semibold">Total</dt>
          <dd className="mt-1 border-t border-divider pt-2 text-right font-semibold">{formatINR(totals.total, { paise: true })}</dd>
        </dl>
      </div>
    </FormModal>
  );
}
