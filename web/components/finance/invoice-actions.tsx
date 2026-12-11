"use client";

import { Ban, Copy, Download, IndianRupee, Mail, MessageCircle, Send } from "lucide-react";
import { useState } from "react";
import { duplicateInvoice, getInvoice, sendReminder, setInvoiceStatus, type InvoiceRow } from "@/lib/api";
import { formatDate, formatIdentifier, formatINR } from "@/lib/format";
import { buildPdf, downloadBlob, type PdfLine } from "@/lib/pdf";
import { useCreate } from "@/components/forms/create-provider";
import { ConfirmDialog } from "@/components/ui/dialog";
import { DropdownMenuItem, DropdownMenuSeparator, DropdownMenuSub, DropdownMenuSubContent, DropdownMenuSubTrigger } from "@/components/ui/dropdown-menu";
import { toast } from "@/components/ui/toast";

const icon = (I: typeof Send) => <I className="size-4" strokeWidth={1.5} aria-hidden="true" />;

export function canRemind(inv: InvoiceRow) {
  return inv.balance > 0 && inv.status !== "Draft" && inv.status !== "Cancelled";
}
export function canRecordPayment(inv: InvoiceRow) {
  return canRemind(inv);
}

async function downloadInvoicePdf(inv: InvoiceRow) {
  try {
    const { invoice, payments, company } = await getInvoice(inv.id);
    const lines: PdfLine[] = [];
    const rules: { x1: number; y: number; x2: number }[] = [];
    const L = 48;
    const R = 547;
    lines.push({ text: "Tax invoice", x: L, y: 64, size: 18, bold: true });
    lines.push({ text: formatIdentifier(invoice.number), x: R, y: 64, size: 12, bold: true, right: true });
    lines.push({ text: `Issued ${formatDate(invoice.issueDate)}  ·  Due ${formatDate(invoice.dueDate)}`.replace(/·/g, "-"), x: L, y: 86 });
    lines.push({ text: "Bill to", x: L, y: 116, bold: true });
    lines.push({ text: invoice.customerName, x: L, y: 132 });
    if (company) {
      lines.push({ text: company.name, x: L, y: 146 });
      lines.push({ text: `${company.city}, ${company.state}`, x: L, y: 160 });
      lines.push({ text: `GSTIN ${formatIdentifier(company.gstin)}`, x: L, y: 174 });
    }
    let y = 210;
    lines.push({ text: "Description", x: L, y, bold: true }, { text: "HSN/SAC", x: 290, y, bold: true }, { text: "Qty", x: 370, y, bold: true, right: true }, { text: "Rate", x: 450, y, bold: true, right: true }, { text: "Amount", x: R, y, bold: true, right: true });
    rules.push({ x1: L, y: y + 6, x2: R });
    for (const it of invoice.items) {
      y += 20;
      lines.push(
        { text: it.description.slice(0, 40), x: L, y },
        { text: it.hsn, x: 290, y },
        { text: String(it.quantity), x: 370, y, right: true },
        { text: formatINR(it.rate, { paise: true }), x: 450, y, right: true },
        { text: formatINR(it.quantity * it.rate, { paise: true }), x: R, y, right: true },
      );
    }
    rules.push({ x1: L, y: y + 8, x2: R });
    const totals: [string, number][] = [["Taxable value", invoice.taxable]];
    if (invoice.intraState) totals.push(["CGST", invoice.cgst], ["SGST", invoice.sgst]);
    else totals.push(["IGST", invoice.igst]);
    totals.push(["Total", invoice.total], ["Paid", invoice.paid], ["Balance due", invoice.balance]);
    y += 12;
    for (const [label, v] of totals) {
      y += 18;
      const bold = label === "Total" || label === "Balance due";
      lines.push({ text: label, x: 400, y, bold }, { text: formatINR(v, { paise: true }), x: R, y, bold, right: true });
    }
    if (payments.length) {
      y += 36;
      lines.push({ text: "Payments received", x: L, y, bold: true });
      for (const p of payments) {
        y += 16;
        lines.push({ text: `${formatDate(p.date)}  ${p.method}  ${p.reference}`, x: L, y }, { text: formatINR(p.amount, { paise: true }), x: R, y, right: true });
      }
    }
    downloadBlob(buildPdf(lines, rules), `${invoice.number}.pdf`);
    toast.success("Invoice downloaded", { description: `${invoice.number}.pdf` });
  } catch (e) {
    console.error(e);
    toast.error("Couldn’t download the invoice", { onRetry: () => downloadInvoicePdf(inv) });
  }
}

/**
 * Invoice actions shared by the table row menu and the invoice drawer: send reminder
 * (WhatsApp / email), record payment, download PDF, duplicate, send draft, cancel.
 */
export function useInvoiceActions(opts: { onDuplicated?: (inv: InvoiceRow) => void } = {}) {
  const openCreate = useCreate();
  const [toCancel, setToCancel] = useState<InvoiceRow | null>(null);
  const [cancelling, setCancelling] = useState(false);

  const remind = async (inv: InvoiceRow, channel: "whatsapp" | "email") => {
    try {
      const res = await sendReminder(inv.id, channel);
      toast.success(`Reminder sent to ${res.to}`, { description: `${formatIdentifier(inv.number)} · via ${channel === "whatsapp" ? "WhatsApp" : "email"}` });
    } catch (e) {
      console.error(e);
      toast.error("Couldn’t send the reminder", { onRetry: () => remind(inv, channel) });
    }
  };

  const duplicate = async (inv: InvoiceRow) => {
    try {
      const copy = await duplicateInvoice(inv.id);
      toast.success("Invoice duplicated", { description: `${formatIdentifier(copy.number)} saved as a draft.` });
      opts.onDuplicated?.(copy);
    } catch (e) {
      console.error(e);
      toast.error("Couldn’t duplicate the invoice", { onRetry: () => duplicate(inv) });
    }
  };

  const sendDraft = async (inv: InvoiceRow) => {
    try {
      await setInvoiceStatus(inv.id, "Sent");
      toast.success("Invoice sent", { description: `${formatIdentifier(inv.number)} to ${inv.customerName}` });
    } catch (e) {
      console.error(e);
      toast.error("Couldn’t send the invoice", { onRetry: () => sendDraft(inv) });
    }
  };

  const confirmCancel = async () => {
    if (!toCancel) return;
    const inv = toCancel;
    setCancelling(true);
    try {
      const { previous } = await setInvoiceStatus(inv.id, "Cancelled");
      setToCancel(null);
      toast.success("Invoice cancelled", {
        description: formatIdentifier(inv.number),
        onUndo: async () => {
          try {
            await setInvoiceStatus(inv.id, previous);
          } catch (e) {
            console.error(e);
            toast.error("Couldn’t restore the invoice");
          }
        },
      });
    } catch (e) {
      console.error(e);
      toast.error("Couldn’t cancel the invoice", { onRetry: confirmCancel });
    } finally {
      setCancelling(false);
    }
  };

  const menuItems = (inv: InvoiceRow) => (
    <>
      {inv.status === "Draft" && (
        <DropdownMenuItem icon={icon(Send)} onSelect={() => sendDraft(inv)}>
          Send invoice
        </DropdownMenuItem>
      )}
      {canRemind(inv) && (
        <DropdownMenuSub>
          <DropdownMenuSubTrigger icon={icon(Send)}>Send reminder</DropdownMenuSubTrigger>
          <DropdownMenuSubContent>
            <DropdownMenuItem icon={icon(MessageCircle)} onSelect={() => remind(inv, "whatsapp")}>
              Via WhatsApp
            </DropdownMenuItem>
            <DropdownMenuItem icon={icon(Mail)} onSelect={() => remind(inv, "email")}>
              Via email
            </DropdownMenuItem>
          </DropdownMenuSubContent>
        </DropdownMenuSub>
      )}
      {canRecordPayment(inv) && (
        <DropdownMenuItem icon={icon(IndianRupee)} onSelect={() => openCreate("payment", { invoiceId: inv.id })}>
          Record payment
        </DropdownMenuItem>
      )}
      <DropdownMenuItem icon={icon(Download)} onSelect={() => downloadInvoicePdf(inv)}>
        Download PDF
      </DropdownMenuItem>
      <DropdownMenuItem icon={icon(Copy)} onSelect={() => duplicate(inv)}>
        Duplicate
      </DropdownMenuItem>
      {inv.status !== "Cancelled" && inv.status !== "Paid" && (
        <>
          <DropdownMenuSeparator />
          <DropdownMenuItem destructive icon={icon(Ban)} onSelect={() => setToCancel(inv)}>
            Cancel invoice
          </DropdownMenuItem>
        </>
      )}
    </>
  );

  const dialogs = (
    <ConfirmDialog
      open={!!toCancel}
      onOpenChange={(o) => !o && setToCancel(null)}
      title={toCancel ? `Cancel ${formatIdentifier(toCancel.number)}?` : "Cancel invoice?"}
      body={toCancel && toCancel.paid > 0 ? `${formatINR(toCancel.paid, { paise: true })} has already been paid against it. The balance will be written off.` : "The customer won’t be able to pay it, and it won’t count towards outstanding."}
      confirmLabel="Cancel invoice"
      cancelLabel="Keep invoice"
      onConfirm={confirmCancel}
      loading={cancelling}
    />
  );

  return { menuItems, dialogs, remind, duplicate, sendDraft, download: downloadInvoicePdf, cancel: setToCancel, recordPayment: (inv: InvoiceRow) => openCreate("payment", { invoiceId: inv.id }) };
}
