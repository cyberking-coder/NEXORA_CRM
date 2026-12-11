"use client";

import { CircleCheck, Download, Ellipsis, FileText, IndianRupee, Send } from "lucide-react";
import Link from "next/link";
import { getInvoice } from "@/lib/api";
import { formatDate, formatDue, formatIdentifier, formatINR } from "@/lib/format";
import { useQuery } from "@/lib/hooks";
import { cn } from "@/lib/utils";
import { InvoiceStatusBadge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Drawer } from "@/components/ui/drawer";
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from "@/components/ui/dropdown-menu";
import { Skeleton, SkeletonGroup } from "@/components/ui/skeleton";
import { EmptyState, ErrorState } from "@/components/ui/states";
import { canRecordPayment, canRemind, useInvoiceActions } from "./invoice-actions";

/** Invoice detail drawer (spec 8.5): 640px, line items, GST split, payment timeline, actions. */
export function InvoiceDrawer({ invoiceId, onClose }: { invoiceId: string | null; onClose: () => void }) {
  return (
    <Drawer open={!!invoiceId} onOpenChange={(o) => !o && onClose()} title="Invoice" hideHeader widthClass="sm:max-w-drawer" bodyClassName="overflow-hidden p-0">
      {invoiceId && <InvoiceDrawerBody id={invoiceId} />}
    </Drawer>
  );
}

function InvoiceDrawerBody({ id }: { id: string }) {
  const q = useQuery(`invoice:${id}`, () => getInvoice(id));
  const actions = useInvoiceActions();

  if (q.status === "error") {
    return q.error?.code === "not_found" ? (
      <EmptyState className="mt-12" icon={FileText} title="Invoice not found" description="It may have been deleted, or the link is out of date." />
    ) : (
      <ErrorState className="mt-12" thing="this invoice" module="finance" error={q.error} onRetry={q.retry} />
    );
  }
  if (!q.data) {
    return (
      <SkeletonGroup visible={q.showSkeleton} label="Loading invoice" className="flex flex-col gap-6 p-5">
        <Skeleton className="h-6 w-48" />
        <Skeleton className="h-4 w-64" />
        <Skeleton className="h-32 w-full" />
        <Skeleton className="h-24 w-full" />
      </SkeletonGroup>
    );
  }

  const { invoice: inv, payments, company, contact } = q.data;
  const due = formatDue(inv.dueDate);
  const totals: { label: string; value: number; strong?: boolean }[] = [{ label: "Taxable value", value: inv.taxable }];
  if (inv.intraState) {
    const rate = inv.taxable ? Math.round(((inv.cgst * 2) / inv.taxable) * 100) / 2 : 0;
    totals.push({ label: `CGST${rate ? ` (${rate}%)` : ""}`, value: inv.cgst }, { label: `SGST${rate ? ` (${rate}%)` : ""}`, value: inv.sgst });
  } else {
    totals.push({ label: "IGST", value: inv.igst });
  }
  totals.push({ label: "Total", value: inv.total, strong: true });

  return (
    <div className="flex h-full flex-col">
      <div className="flex-1 overflow-y-auto scrollbar-thin">
        {/* Header — the drawer's own title row is visually hidden; this is the visible one. */}
        <div className="border-b border-divider px-5 py-4 pr-14">
          <div className="flex flex-wrap items-center gap-2">
            <h2 className="whitespace-nowrap text-h1 text-text-primary">{formatIdentifier(inv.number)}</h2>
            <InvoiceStatusBadge status={inv.isOverdue ? "Overdue" : inv.displayStatus} />
          </div>
          <p className="mt-1 text-body-sm text-text-secondary">
            Issued {formatDate(inv.issueDate)} ·{" "}
            <span className={cn(inv.isOverdue && "font-medium text-danger-fg")}>{inv.balance > 0 && inv.status !== "Draft" ? `Due ${due.label.toLowerCase()}` : `Due ${formatDate(inv.dueDate)}`}</span>
          </p>
        </div>

        <div className="flex flex-col gap-6 px-5 py-5">
          <dl className="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div className="sm:col-span-2">
              <dt className="text-caption font-medium text-text-secondary">Bill to</dt>
              <dd className="mt-1 text-body text-text-primary">
                {contact ? (
                  <Link href={`/contacts/${contact.id}`} className="font-medium hover:text-primary-600 hover:underline">
                    {contact.name}
                  </Link>
                ) : (
                  inv.customerName
                )}
                {company && (
                  <span className="block text-body-sm text-text-secondary">
                    {company.name} · {company.city}, {company.state}
                    <span className="block whitespace-nowrap">GSTIN {formatIdentifier(company.gstin)}</span>
                  </span>
                )}
              </dd>
            </div>
            <div>
              <dt className="text-caption font-medium text-text-secondary">Balance due</dt>
              <dd className={cn("mt-1 text-metric font-semibold tabular", inv.isOverdue ? "text-danger-fg" : "text-text-primary")}>{formatINR(inv.balance, { paise: true })}</dd>
              <dd className="text-caption text-text-secondary">{inv.intraState ? "Intra-state supply" : "Inter-state supply"}</dd>
            </div>
          </dl>

          <section aria-labelledby="inv-items">
            <h3 id="inv-items" className="mb-2 text-h3 text-text-primary">
              Line items
            </h3>
            <div className="relative overflow-x-auto rounded-md border border-border scrollbar-thin" tabIndex={0} role="region" aria-labelledby="inv-items">
              <table className="w-full min-w-[520px] text-body-sm">
                <caption className="sr-only">Line items for {inv.number}</caption>
                <thead className="bg-subtle text-caption text-text-secondary">
                  <tr>
                    <th scope="col" className="h-9 px-3 text-left font-medium">Description</th>
                    <th scope="col" className="h-9 px-3 text-left font-medium">HSN/SAC</th>
                    <th scope="col" className="h-9 px-3 text-right font-medium">Qty</th>
                    <th scope="col" className="h-9 px-3 text-right font-medium">Rate</th>
                    <th scope="col" className="h-9 px-3 text-right font-medium">GST</th>
                    <th scope="col" className="h-9 px-3 text-right font-medium">Amount</th>
                  </tr>
                </thead>
                <tbody>
                  {inv.items.map((it, i) => (
                    <tr key={i} className="border-t border-divider">
                      <td className="px-3 py-2 text-text-primary">{it.description}</td>
                      <td className="px-3 py-2 tabular">{it.hsn}</td>
                      <td className="px-3 py-2 text-right tabular">{it.quantity}</td>
                      <td className="px-3 py-2 text-right tabular">{formatINR(it.rate, { paise: true })}</td>
                      <td className="px-3 py-2 text-right tabular">{it.gstRate}%</td>
                      <td className="px-3 py-2 text-right tabular text-text-primary">{formatINR(it.quantity * it.rate, { paise: true })}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <dl className="ml-auto mt-3 flex max-w-form flex-col gap-1.5 text-body-sm sm:w-72">
              {totals.map((t) => (
                <div key={t.label} className={cn("flex justify-between gap-4", t.strong && "border-t border-divider pt-2 text-body font-semibold text-text-primary")}>
                  <dt className={t.strong ? undefined : "text-text-secondary"}>{t.label}</dt>
                  <dd className="tabular">{formatINR(t.value, { paise: true })}</dd>
                </div>
              ))}
              <div className="flex justify-between gap-4">
                <dt className="text-text-secondary">Paid</dt>
                <dd className="tabular">{formatINR(inv.paid, { paise: true })}</dd>
              </div>
            </dl>
          </section>

          <section aria-labelledby="inv-payments">
            <h3 id="inv-payments" className="mb-2 text-h3 text-text-primary">
              Payments
            </h3>
            {payments.length === 0 ? (
              <p className="text-body-sm text-text-secondary">{inv.status === "Draft" ? "This invoice hasn’t been sent yet." : "No payments recorded yet."}</p>
            ) : (
              <ol className="flex flex-col">
                {payments.map((p, i) => (
                  <li key={p.id} className="relative flex gap-3 pb-4 last:pb-0">
                    {i < payments.length - 1 && <span className="absolute left-3 top-7 h-[calc(100%-24px)] w-px bg-divider" aria-hidden="true" />}
                    <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-success-bg text-success-fg">
                      <CircleCheck className="size-4" strokeWidth={1.5} aria-hidden="true" />
                    </span>
                    <div className="min-w-0 flex-1">
                      <p className="flex flex-wrap justify-between gap-x-3 text-body text-text-primary">
                        <span>
                          {formatINR(p.amount, { paise: true })} via {p.method}
                        </span>
                        <span className="text-body-sm text-text-secondary tabular">{formatDate(p.date)}</span>
                      </p>
                      <p className="truncate text-caption text-text-secondary">Ref. {p.reference || "—"}</p>
                    </div>
                  </li>
                ))}
              </ol>
            )}
          </section>
        </div>
      </div>

      <div className="flex flex-wrap items-center justify-end gap-2 border-t border-divider px-5 py-3">
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <Button variant="ghost" size="icon" aria-label="More invoice actions" className="mr-auto">
              <Ellipsis strokeWidth={1.5} aria-hidden="true" />
            </Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="start">{actions.menuItems(inv)}</DropdownMenuContent>
        </DropdownMenu>
        <Button variant="secondary" onClick={() => actions.download(inv)} icon={<Download strokeWidth={1.5} aria-hidden="true" />}>
          Download PDF
        </Button>
        {inv.status === "Draft" ? (
          <Button variant="primary" onClick={() => actions.sendDraft(inv)} icon={<Send strokeWidth={1.5} aria-hidden="true" />}>
            Send invoice
          </Button>
        ) : (
          <>
            {canRemind(inv) && (
              <Button variant="secondary" onClick={() => actions.remind(inv, "whatsapp")} icon={<Send strokeWidth={1.5} aria-hidden="true" />}>
                Send reminder
              </Button>
            )}
            {canRecordPayment(inv) && (
              <Button variant="primary" onClick={() => actions.recordPayment(inv)} icon={<IndianRupee strokeWidth={1.5} aria-hidden="true" />}>
                Record payment
              </Button>
            )}
          </>
        )}
      </div>
      {actions.dialogs}
    </div>
  );
}
