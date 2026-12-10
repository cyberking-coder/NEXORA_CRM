"use client";

import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { getFinance, recordPayment, type InvoiceRow } from "@/lib/api";
import { formatDate, formatIdentifier, formatINR } from "@/lib/format";
import { focusFirstError, fromDateInput, parseAmount, toDateInput, useForm, type Errors } from "@/lib/form";
import { PAYMENT_METHODS, type PaymentMethod } from "@/lib/types";
import { Field, Input } from "@/components/ui/field";
import { Select } from "@/components/ui/select";
import { toast } from "@/components/ui/toast";
import { FieldPair, FormModal } from "./form-modal";

interface Values {
  invoiceId: string;
  amount: string;
  method: PaymentMethod;
  reference: string;
  date: string;
}

export function RecordPaymentModal({ open, onOpenChange, defaults }: { open: boolean; onOpenChange: (o: boolean) => void; defaults?: { invoiceId?: string } }) {
  const [openInvoices, setOpenInvoices] = useState<InvoiceRow[]>([]);
  useEffect(() => {
    if (!open) return;
    getFinance({ key: "month" })
      .then((d) => setOpenInvoices(d.invoices.filter((i) => i.balance > 0 && i.status !== "Draft" && i.status !== "Cancelled")))
      .catch((e) => console.error(e));
  }, [open]);

  const initial = useMemo<Values>(() => ({ invoiceId: defaults?.invoiceId ?? "", amount: "", method: "UPI", reference: "", date: toDateInput(Date.now()) }), [defaults?.invoiceId]);
  const invoice = (id: string) => openInvoices.find((i) => i.id === id);
  const validate = useCallback(
    (v: Values): Errors<Values> => {
      const e: Errors<Values> = {};
      if (!v.invoiceId) e.invoiceId = "Required. Choose an invoice.";
      const amt = parseAmount(v.amount);
      const inv = openInvoices.find((i) => i.id === v.invoiceId);
      if (!v.amount.trim()) e.amount = "Required. Enter the amount received.";
      else if (!(amt > 0)) e.amount = "Enter an amount greater than zero.";
      else if (inv && amt > inv.balance + 0.005) e.amount = `Can’t be more than the balance of ${formatINR(inv.balance, { paise: true })}.`;
      if (!v.date) e.date = "Required. Choose the payment date.";
      return e;
    },
    [openInvoices],
  );
  const form = useForm<Values>(initial, validate);
  const [submitting, setSubmitting] = useState(false);
  // Start from the latest defaults every time the modal opens.
  useEffect(() => {
    if (open) form.reset(initial);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open]);
  const ref = useRef<HTMLDivElement>(null);

  // Default the amount to the balance when an invoice is chosen.
  const chosen = invoice(form.values.invoiceId);
  useEffect(() => {
    if (chosen && !form.values.amount) form.set("amount", String(chosen.balance));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [chosen?.id]);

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
      const p = await recordPayment({ invoiceId: form.values.invoiceId, amount: parseAmount(form.values.amount), method: form.values.method, reference: form.values.reference.trim(), date: fromDateInput(form.values.date) });
      toast.success("Payment recorded", { description: `${formatINR(p.amount, { paise: true })} against ${p.invoiceNumber}` });
      close(false);
    } catch (err) {
      console.error(err);
      toast.error("Couldn’t record the payment", { description: "Your details are still in the form.", onRetry: submit });
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <FormModal open={open} onOpenChange={close} title="Record payment" dirty={form.dirty} submitLabel="Record payment" submitting={submitting} onSubmit={submit} formId="record-payment">
      <div ref={ref} className="flex flex-col gap-4">
        <Field label="Invoice" required error={form.errors.invoiceId} helper={chosen ? `${chosen.customerName} · balance ${formatINR(chosen.balance, { paise: true })}` : undefined}>
          <Select
            value={form.values.invoiceId || null}
            onChange={(v) => form.set("invoiceId", v)}
            onBlur={() => form.blur("invoiceId")}
            placeholder={openInvoices.length ? "Search open invoices" : "Loading invoices…"}
            options={openInvoices.map((i) => ({ value: i.id, label: formatIdentifier(i.number), description: `${i.customerName} · ${formatINR(i.balance, { paise: true })} due` }))}
          />
        </Field>
        <FieldPair>
          <Field label="Amount" required error={form.errors.amount}>
            <Input prefix="₹" inputMode="decimal" className="tabular" {...form.bind("amount")} />
          </Field>
          <Field label="Payment date" required error={form.errors.date} helper={form.values.date ? formatDate(fromDateInput(form.values.date)) : undefined}>
            <Input type="date" {...form.bind("date")} />
          </Field>
        </FieldPair>
        <FieldPair>
          <Field label="Method" required>
            <Select<PaymentMethod> value={form.values.method} onChange={(v) => form.set("method", v)} options={PAYMENT_METHODS.map((m) => ({ value: m, label: m }))} />
          </Field>
          <Field label="Reference" helper="UTR, cheque or card reference">
            <Input {...form.bind("reference")} />
          </Field>
        </FieldPair>
      </div>
    </FormModal>
  );
}
