"use client";

import { createContext, useCallback, useContext, useMemo, useState, type ReactNode } from "react";
import { NewContactModal } from "./contact-form";
import { NewDealModal, type DealDefaults } from "./deal-form";
import { NewInvoiceModal } from "./invoice-form";
import { RecordPaymentModal } from "./payment-form";
import { NewTaskModal } from "./task-form";

export type CreateKind = "contact" | "deal" | "invoice" | "task" | "payment";
interface Defaults {
  contactId?: string;
  invoiceId?: string;
  stage?: DealDefaults["stage"];
  pipeline?: DealDefaults["pipeline"];
}

const CreateContext = createContext<{ openCreate: (kind: CreateKind, defaults?: Defaults) => void } | null>(null);

/** One place that owns every create flow, so the topbar, pages and palette open the same forms. */
export function CreateProvider({ children }: { children: ReactNode }) {
  const [open, setOpen] = useState<CreateKind | null>(null);
  const [defaults, setDefaults] = useState<Defaults>({});
  const openCreate = useCallback((kind: CreateKind, d: Defaults = {}) => {
    setDefaults(d);
    setOpen(kind);
  }, []);
  const value = useMemo(() => ({ openCreate }), [openCreate]);
  const onOpenChange = (kind: CreateKind) => (o: boolean) => setOpen(o ? kind : null);
  return (
    <CreateContext.Provider value={value}>
      {children}
      <NewContactModal open={open === "contact"} onOpenChange={onOpenChange("contact")} />
      <NewDealModal open={open === "deal"} onOpenChange={onOpenChange("deal")} defaults={defaults} />
      <NewInvoiceModal open={open === "invoice"} onOpenChange={onOpenChange("invoice")} defaults={defaults} />
      <RecordPaymentModal open={open === "payment"} onOpenChange={onOpenChange("payment")} defaults={defaults} />
      <NewTaskModal open={open === "task"} onOpenChange={onOpenChange("task")} defaults={defaults} />
    </CreateContext.Provider>
  );
}

export function useCreate() {
  const ctx = useContext(CreateContext);
  if (!ctx) throw new Error("useCreate must be used inside CreateProvider");
  return ctx.openCreate;
}
