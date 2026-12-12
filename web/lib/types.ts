export type ID = string;

/** The seven system roles (docs/PERMISSIONS.md). The demo data uses four of them. */
export type Role = "Owner" | "Admin" | "Sales manager" | "Sales rep" | "Accountant" | "Support" | "Read-only";

export interface TeamMember {
  id: ID;
  name: string;
  email: string;
  role: Role;
  /** Monthly won-value target, ₹. */
  target: number;
}

export const CONTACT_STATUSES = ["New", "Contacted", "Qualified", "Proposal", "Customer", "Lost"] as const;
export type ContactStatus = (typeof CONTACT_STATUSES)[number];

export const LEAD_SOURCES = ["Meta ads", "Google ads", "Website", "WhatsApp", "Referral", "Walk-in", "Import", "IndiaMART", "Webinar"] as const;
export type LeadSource = (typeof LEAD_SOURCES)[number];

export interface Company {
  id: ID;
  name: string;
  industry: string;
  size: string;
  city: string;
  state: string;
  gstin: string;
}

export interface Contact {
  id: ID;
  name: string;
  email: string;
  phone: string;
  companyId: ID | null;
  jobTitle: string | null;
  city: string | null;
  leadSource: LeadSource;
  ownerId: ID;
  followerIds: ID[];
  status: ContactStatus;
  tags: string[];
  createdAt: string;
  lastActivityAt: string | null;
  aiSummary: string | null;
}

export const DEAL_STAGES = ["new", "qualified", "proposal", "negotiation", "won", "lost"] as const;
export type DealStage = (typeof DEAL_STAGES)[number];
export const DEAL_STAGE_LABEL: Record<DealStage, string> = {
  new: "New lead",
  qualified: "Qualified",
  proposal: "Proposal",
  negotiation: "Negotiation",
  won: "Won",
  lost: "Lost",
};
/** Win probability per stage, used for the weighted forecast. */
export const DEAL_STAGE_PROBABILITY: Record<DealStage, number> = {
  new: 0.1,
  qualified: 0.3,
  proposal: 0.5,
  negotiation: 0.7,
  won: 1,
  lost: 0,
};

export const PRIORITIES = ["High", "Medium", "Low"] as const;
export type Priority = (typeof PRIORITIES)[number];

export const PIPELINES = ["Sales", "Partnerships"] as const;
export type Pipeline = (typeof PIPELINES)[number];

export interface Deal {
  id: ID;
  name: string;
  pipeline: Pipeline;
  companyId: ID | null;
  contactId: ID;
  value: number;
  stage: DealStage;
  priority: Priority;
  closeDate: string;
  ownerId: ID;
  /** Order within its stage column. */
  order: number;
  createdAt: string;
  wonAt: string | null;
  lostReason: string | null;
  lostNote: string | null;
}

export const LOST_REASONS = ["Price too high", "Chose a competitor", "No budget", "No response", "Timing not right", "Other"] as const;

export type ActivityType = "call" | "email" | "whatsapp" | "sms" | "note" | "meeting" | "payment" | "stage";
export const COMMUNICATION_TYPES: ActivityType[] = ["call", "email", "whatsapp", "sms"];

export interface Activity {
  id: ID;
  contactId: ID;
  type: ActivityType;
  title: string;
  body: string | null;
  actorId: ID;
  at: string;
}

export interface Task {
  id: ID;
  title: string;
  dueAt: string;
  contactId: ID | null;
  assigneeId: ID;
  done: boolean;
}

export const INVOICE_STATUSES = ["Draft", "Sent", "Partially paid", "Paid", "Overdue", "Cancelled"] as const;
export type InvoiceStatus = (typeof INVOICE_STATUSES)[number];

export interface LineItem {
  description: string;
  hsn: string;
  quantity: number;
  rate: number;
  /** GST rate in percent, e.g. 18. */
  gstRate: number;
}

export interface Invoice {
  id: ID;
  number: string;
  contactId: ID;
  companyId: ID | null;
  issueDate: string;
  dueDate: string;
  items: LineItem[];
  /** Supplier and place of supply in the same state → CGST + SGST, else IGST. */
  intraState: boolean;
  status: InvoiceStatus;
  /** Amount paid so far, ₹ with paise. */
  paid: number;
  sentAt: string | null;
}

export const PAYMENT_METHODS = ["UPI", "Card", "Bank transfer", "Cash", "Cheque"] as const;
export type PaymentMethod = (typeof PAYMENT_METHODS)[number];

export interface Payment {
  id: ID;
  invoiceId: ID;
  contactId: ID;
  date: string;
  method: PaymentMethod;
  reference: string;
  amount: number;
}

export interface MonthlyFinance {
  /** ISO date of the first day of the month (IST). */
  month: string;
  revenue: number;
  expenses: number;
}

export interface DocumentFile {
  id: ID;
  contactId: ID;
  name: string;
  size: number;
  uploadedById: ID;
  at: string;
}

export interface Ticket {
  id: ID;
  number: string;
  contactId: ID;
  subject: string;
  priority: Priority;
  status: "Open" | "Pending" | "Resolved";
  updatedAt: string;
}

export interface AppNotification {
  id: ID;
  kind: "payment" | "deal" | "task" | "mention" | "invoice";
  text: string;
  at: string;
  read: boolean;
  href: string;
}

// ── Derived helpers ─────────────────────────────────────────────────────────────────────

export interface InvoiceTotals {
  taxable: number;
  cgst: number;
  sgst: number;
  igst: number;
  total: number;
  balance: number;
}

const round2 = (n: number) => Math.round(n * 100) / 100;

export function invoiceTotals(inv: Pick<Invoice, "items" | "intraState" | "paid" | "status">): InvoiceTotals {
  const taxable = round2(inv.items.reduce((s, i) => s + i.quantity * i.rate, 0));
  const tax = round2(inv.items.reduce((s, i) => s + (i.quantity * i.rate * i.gstRate) / 100, 0));
  const cgst = inv.intraState ? round2(tax / 2) : 0;
  const sgst = inv.intraState ? round2(tax - cgst) : 0;
  const igst = inv.intraState ? 0 : tax;
  const total = round2(taxable + tax);
  const balance = inv.status === "Cancelled" ? 0 : round2(Math.max(0, total - inv.paid));
  return { taxable, cgst, sgst, igst, total, balance };
}
