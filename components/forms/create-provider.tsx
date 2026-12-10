"use client";

import dynamic from "next/dynamic";
import { createContext, useCallback, useContext, useMemo, useState, type ReactNode } from "react";
import type { DealDefaults } from "./deal-form";

// Forms load on first use: they are not needed to render any page.
const NewContactModal = dynamic(() => import("./contact-form").then((m) => m.NewContactModal), { ssr: false });
const NewDealModal = dynamic(() => import("./deal-form").then((m) => m.NewDealModal), { ssr: false });
const NewInvoiceModal = dynamic(() => import("./invoice-form").then((m) => m.NewInvoiceModal), { ssr: false });
const RecordPaymentModal = dynamic(() => import("./payment-form").then((m) => m.RecordPaymentModal), { ssr: false });
const NewTaskModal = dynamic(() => import("./task-form").then((m) => m.NewTaskModal), { ssr: false });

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
  // Kinds opened at least once stay mounted so their close animation and state behave normally.
  const [used, setUsed] = useState<Set<CreateKind>>(() => new Set());
  const openCreate = useCallback((kind: CreateKind, d: Defaults = {}) => {
    setDefaults(d);
    setUsed((u) => (u.has(kind) ? u : new Set(u).add(kind)));
    setOpen(kind);
  }, []);
  const value = useMemo(() => ({ openCreate }), [openCreate]);
  const onOpenChange = (kind: CreateKind) => (o: boolean) => setOpen(o ? kind : null);
  return (
    <CreateContext.Provider value={value}>
      {children}
      {used.has("contact") && <NewContactModal open={open === "contact"} onOpenChange={onOpenChange("contact")} />}
      {used.has("deal") && <NewDealModal open={open === "deal"} onOpenChange={onOpenChange("deal")} defaults={defaults} />}
      {used.has("invoice") && <NewInvoiceModal open={open === "invoice"} onOpenChange={onOpenChange("invoice")} defaults={defaults} />}
      {used.has("payment") && <RecordPaymentModal open={open === "payment"} onOpenChange={onOpenChange("payment")} defaults={defaults} />}
      {used.has("task") && <NewTaskModal open={open === "task"} onOpenChange={onOpenChange("task")} defaults={defaults} />}
    </CreateContext.Provider>
  );
}

export function useCreate() {
  const ctx = useContext(CreateContext);
  if (!ctx) throw new Error("useCreate must be used inside CreateProvider");
  return ctx.openCreate;
}
