/**
 * Mock API for NEXORA. There is no backend yet, so this module plays the role of the API:
 * every function is async, adds realistic latency and reads/mutates the in-memory seed.
 * When a real backend exists, replace the bodies here and keep the signatures.
 *
 * QA overrides (development only, read from the page URL):
 *   ?state=loading    queries never resolve (skeletons)
 *   ?state=empty      queries resolve with no data (empty states)
 *   ?state=error      queries reject (error states)
 *   ?state=forbidden  queries reject with a permission error
 *   ?fail=1           mutations reject (rollback / error toasts)
 */
import * as db from "@/lib/mock/seed";
import { NOW } from "@/lib/mock/seed";
import {
  DEAL_STAGE_PROBABILITY,
  invoiceTotals,
  type Activity,
  type ActivityType,
  type Company,
  type Contact,
  type ContactStatus,
  type Deal,
  type DealStage,
  type DocumentFile,
  type ID,
  type Invoice,
  type InvoiceStatus,
  type InvoiceTotals,
  type LeadSource,
  type LineItem,
  type Payment,
  type PaymentMethod,
  type Pipeline,
  type Priority,
  type Task,
  type TeamMember,
  type Ticket,
  type AppNotification,
} from "@/lib/types";
import { istDayDiff } from "@/lib/format";
import { sleep } from "@/lib/utils";

// ── Errors and QA overrides ─────────────────────────────────────────────────────────────

export class ApiError extends Error {
  constructor(
    message: string,
    public readonly code: "network" | "forbidden" | "not_found" | "validation" = "network",
  ) {
    super(message);
    this.name = "ApiError";
  }
}

type QaState = "loading" | "empty" | "error" | "forbidden" | null;

function qaParam(name: string): string | null {
  if (typeof window === "undefined") return null;
  return new URLSearchParams(window.location.search).get(name);
}
export function qaState(): QaState {
  const v = qaParam("state");
  return v === "loading" || v === "empty" || v === "error" || v === "forbidden" ? v : null;
}

const latency = () => sleep(220 + Math.random() * 260);

/** Wraps a read. `empty` is what the query returns in the empty QA state. */
async function query<T>(read: () => T, empty: () => T): Promise<T> {
  const state = qaState();
  if (state === "loading") return new Promise<T>(() => {});
  await latency();
  if (state === "error") throw new ApiError("Simulated network failure (QA ?state=error)");
  if (state === "forbidden") throw new ApiError("Simulated permission error", "forbidden");
  if (state === "empty") return empty();
  // Return copies so callers never mutate the database by accident.
  return structuredClone(read());
}

/** Wraps a write. */
async function mutate<T>(write: () => T): Promise<T> {
  await latency();
  if (qaParam("fail") === "1") throw new ApiError("Simulated failure (QA ?fail=1)");
  const result = write();
  emitChange();
  return structuredClone(result);
}

// ── Change subscription (lets every open view refresh after a mutation) ────────────────

type Listener = () => void;
const listeners = new Set<Listener>();
export function subscribe(listener: Listener) {
  listeners.add(listener);
  return () => {
    listeners.delete(listener);
  };
}
function emitChange() {
  listeners.forEach((l) => l());
}

// ── Lookups ─────────────────────────────────────────────────────────────────────────────

const MIN = 60_000;
const HOUR = 60 * MIN;
const DAY = 24 * HOUR;
const byId = <T extends { id: ID }>(arr: T[], id: ID | null | undefined) => (id ? arr.find((x) => x.id === id) ?? null : null);
const now = () => Date.now();
let seq = 10_000;
const newId = (prefix: string) => `${prefix}${++seq}`;

export function currentUser(): TeamMember {
  return byId(db.team, db.CURRENT_USER_ID)!;
}
export function teamMembers(): TeamMember[] {
  return db.team;
}

// ── Date ranges ─────────────────────────────────────────────────────────────────────────

export type RangeKey = "today" | "7d" | "month" | "quarter" | "custom";
export interface DateRange {
  key: RangeKey;
  from?: string;
  to?: string;
}
export interface ResolvedRange {
  start: number;
  end: number;
  prevStart: number;
  prevEnd: number;
  label: string;
}

function istStartOfDay(ms: number) {
  const ist = new Date(ms + 5.5 * HOUR);
  return Date.UTC(ist.getUTCFullYear(), ist.getUTCMonth(), ist.getUTCDate()) - 5.5 * HOUR;
}
function istMonthStart(ms: number, offset = 0) {
  const ist = new Date(ms + 5.5 * HOUR);
  return Date.UTC(ist.getUTCFullYear(), ist.getUTCMonth() + offset, 1) - 5.5 * HOUR;
}
function istQuarterStart(ms: number) {
  const ist = new Date(ms + 5.5 * HOUR);
  const m = ist.getUTCMonth();
  return Date.UTC(ist.getUTCFullYear(), m - (m % 3), 1) - 5.5 * HOUR;
}

export function resolveRange(range: DateRange, at = now()): ResolvedRange {
  switch (range.key) {
    case "today": {
      const start = istStartOfDay(at);
      return { start, end: at, prevStart: start - DAY, prevEnd: at - DAY, label: "vs yesterday" };
    }
    case "7d": {
      const start = istStartOfDay(at) - 6 * DAY;
      return { start, end: at, prevStart: start - 7 * DAY, prevEnd: start, label: "vs previous 7 days" };
    }
    case "quarter": {
      const start = istQuarterStart(at);
      const prevStart = istQuarterStart(start - DAY);
      return { start, end: at, prevStart, prevEnd: prevStart + (at - start), label: "vs last quarter" };
    }
    case "custom": {
      const start = range.from ? istStartOfDay(Date.parse(range.from)) : istMonthStart(at);
      const end = range.to ? istStartOfDay(Date.parse(range.to)) + DAY - 1 : at;
      const len = end - start;
      return { start, end, prevStart: start - len - 1, prevEnd: start - 1, label: "vs previous period" };
    }
    case "month":
    default: {
      const start = istMonthStart(at);
      const prevStart = istMonthStart(at, -1);
      return { start, end: at, prevStart, prevEnd: prevStart + (at - start), label: "vs last month" };
    }
  }
}

const inRange = (iso: string | null, start: number, end: number) => {
  if (!iso) return false;
  const t = Date.parse(iso);
  return t >= start && t <= end;
};

// ── View models ─────────────────────────────────────────────────────────────────────────

export interface ContactRow extends Contact {
  companyName: string | null;
  ownerName: string;
}
function toContactRow(c: Contact): ContactRow {
  return { ...c, companyName: byId(db.companies, c.companyId)?.name ?? null, ownerName: byId(db.team, c.ownerId)?.name ?? "Unassigned" };
}

export interface DealCard extends Deal {
  companyName: string | null;
  contactName: string;
  ownerName: string;
}
function toDealCard(d: Deal): DealCard {
  return {
    ...d,
    companyName: byId(db.companies, d.companyId)?.name ?? null,
    contactName: byId(db.contacts, d.contactId)?.name ?? "Unknown contact",
    ownerName: byId(db.team, d.ownerId)?.name ?? "Unassigned",
  };
}

export interface InvoiceRow extends Invoice, InvoiceTotals {
  customerName: string;
  companyName: string | null;
  /** Status shown to users: Partially-paid past due stays "Partially paid", Sent past due becomes "Overdue". */
  displayStatus: InvoiceStatus;
  isOverdue: boolean;
}
function toInvoiceRow(inv: Invoice): InvoiceRow {
  const totals = invoiceTotals(inv);
  // Overdue from the day after the due date (IST), never on the due date itself.
  const pastDue = istDayDiff(inv.dueDate, now()) > 0;
  const awaiting = inv.status === "Sent" || inv.status === "Overdue" || inv.status === "Partially paid";
  const overdue = awaiting && pastDue;
  const contact = byId(db.contacts, inv.contactId);
  return {
    ...inv,
    ...totals,
    customerName: contact?.name ?? "Unknown",
    companyName: byId(db.companies, inv.companyId)?.name ?? null,
    displayStatus: inv.status === "Partially paid" ? inv.status : awaiting ? (overdue ? "Overdue" : "Sent") : inv.status,
    isOverdue: overdue && totals.balance > 0,
  };
}

export interface PaymentRow extends Payment {
  customerName: string;
  invoiceNumber: string;
}
function toPaymentRow(p: Payment): PaymentRow {
  return { ...p, customerName: byId(db.contacts, p.contactId)?.name ?? "Unknown", invoiceNumber: byId(db.invoices, p.invoiceId)?.number ?? "—" };
}

export interface ActivityItem extends Activity {
  actorName: string;
  contactName: string;
}
function toActivityItem(a: Activity): ActivityItem {
  return { ...a, actorName: byId(db.team, a.actorId)?.name ?? "Someone", contactName: byId(db.contacts, a.contactId)?.name ?? "Unknown" };
}

export interface TaskItem extends Task {
  contactName: string | null;
  assigneeName: string;
}
function toTaskItem(t: Task): TaskItem {
  return { ...t, contactName: byId(db.contacts, t.contactId)?.name ?? null, assigneeName: byId(db.team, t.assigneeId)?.name ?? "Unassigned" };
}

// ── Dashboard ───────────────────────────────────────────────────────────────────────────

export interface Kpi {
  value: number;
  previous: number;
  spark: number[];
}
export interface DashboardData {
  rangeLabel: string;
  revenue: Kpi;
  pipeline: Kpi & { activeDeals: number };
  conversion: Kpi;
  outstanding: Kpi & { overdue: number };
  monthly: { month: string; revenue: number; expenses: number; profit: number }[];
  stages: { stage: DealStage; count: number; value: number }[];
  funnel: { label: string; count: number }[];
  topSource: { source: LeadSource; won: number } | null;
  outstandingInvoices: InvoiceRow[];
  recentActivity: ActivityItem[];
  upcomingTasks: TaskItem[];
  team: { member: TeamMember; won: number }[];
}

function sumPayments(start: number, end: number) {
  return db.payments.filter((p) => inRange(p.date, start, end)).reduce((s, p) => s + p.amount, 0);
}
function sparkline(start: number, end: number, fn: (s: number, e: number) => number, points = 8) {
  const step = (end - start) / points;
  return Array.from({ length: points }, (_, i) => fn(start + i * step, start + (i + 1) * step));
}
function conversionRate(start: number, end: number) {
  const created = db.contacts.filter((c) => inRange(c.createdAt, start - 60 * DAY, end));
  if (!created.length) return 0;
  return (created.filter((c) => c.status === "Customer").length / created.length) * 100;
}

export function monthlyFinance(months: number) {
  const out: { month: string; revenue: number; expenses: number; profit: number }[] = [];
  for (let i = months - 1; i >= 0; i--) {
    const start = istMonthStart(now(), -i);
    const end = istMonthStart(now(), -i + 1) - 1;
    const revenue = Math.round(sumPayments(start, end));
    const expenses = db.monthlyExpenses.find((m) => Math.abs(Date.parse(m.month) - start) < DAY)?.amount ?? 0;
    out.push({ month: new Date(start).toISOString(), revenue, expenses, profit: revenue - expenses });
  }
  return out;
}

function openDeals(pipeline: Pipeline = "Sales") {
  return db.deals.filter((d) => d.pipeline === pipeline && d.stage !== "won" && d.stage !== "lost");
}

function outstandingAt(at: number) {
  return db.invoices
    .filter((i) => i.status !== "Draft" && i.status !== "Cancelled" && Date.parse(i.issueDate) <= at)
    .reduce((s, i) => {
      const paidBy = db.payments.filter((p) => p.invoiceId === i.id && Date.parse(p.date) <= at).reduce((a, p) => a + p.amount, 0);
      return s + Math.max(0, invoiceTotals(i).total - paidBy);
    }, 0);
}

export function getDashboard(range: DateRange): Promise<DashboardData> {
  return query(
    () => {
      const r = resolveRange(range);
      const open = openDeals();
      const pipelineValue = open.reduce((s, d) => s + d.value, 0);
      const prevPipelineValue = db.deals.filter((d) => d.pipeline === "Sales" && Date.parse(d.createdAt) <= r.prevEnd && (d.stage !== "won" && d.stage !== "lost" ? true : Date.parse(d.wonAt ?? d.closeDate) > r.prevEnd)).reduce((s, d) => s + d.value, 0);
      const rows = db.invoices.map(toInvoiceRow);
      const outstandingRows = rows.filter((i) => i.balance > 0 && i.status !== "Draft" && i.status !== "Cancelled");
      const outstanding = outstandingRows.reduce((s, i) => s + i.balance, 0);
      const overdue = outstandingRows.filter((i) => i.isOverdue).reduce((s, i) => s + i.balance, 0);

      const created = db.contacts.filter((c) => inRange(c.createdAt, r.start - 60 * DAY, r.end));
      const contacted = created.filter((c) => c.status !== "New");
      const qualified = created.filter((c) => c.status === "Qualified" || c.status === "Proposal" || c.status === "Customer");
      const won = created.filter((c) => c.status === "Customer");
      const sourceCounts = new Map<LeadSource, number>();
      won.forEach((c) => sourceCounts.set(c.leadSource, (sourceCounts.get(c.leadSource) ?? 0) + 1));
      const top = [...sourceCounts.entries()].sort((a, b) => b[1] - a[1])[0];

      const stages: DealStage[] = ["new", "qualified", "proposal", "negotiation"];
      const me = db.CURRENT_USER_ID;
      return {
        rangeLabel: r.label,
        revenue: { value: sumPayments(r.start, r.end), previous: sumPayments(r.prevStart, r.prevEnd), spark: sparkline(r.start, r.end, sumPayments) },
        pipeline: { value: pipelineValue, previous: prevPipelineValue, activeDeals: open.length, spark: [] },
        conversion: { value: conversionRate(r.start, r.end), previous: conversionRate(r.prevStart, r.prevEnd), spark: [] },
        outstanding: { value: outstanding, previous: outstandingAt(r.prevEnd), overdue, spark: [] },
        monthly: monthlyFinance(12),
        stages: stages.map((stage) => {
          const ds = open.filter((d) => d.stage === stage);
          return { stage, count: ds.length, value: ds.reduce((s, d) => s + d.value, 0) };
        }),
        funnel: [
          { label: "Leads", count: created.length },
          { label: "Contacted", count: contacted.length },
          { label: "Qualified", count: qualified.length },
          { label: "Won", count: won.length },
        ],
        topSource: top ? { source: top[0], won: top[1] } : null,
        outstandingInvoices: outstandingRows
          .sort((a, b) => Number(b.isOverdue) - Number(a.isOverdue) || Date.parse(a.dueDate) - Date.parse(b.dueDate))
          .slice(0, 5),
        recentActivity: [...db.activities]
          .sort((a, b) => Date.parse(b.at) - Date.parse(a.at))
          .slice(0, 5)
          .map(toActivityItem),
        upcomingTasks: db.tasks
          .filter((t) => !t.done && t.assigneeId === me)
          .sort((a, b) => Date.parse(a.dueAt) - Date.parse(b.dueAt))
          .slice(0, 5)
          .map(toTaskItem),
        team: db.team
          .filter((m) => m.target > 0)
          .map((member) => ({
            member,
            won: db.deals.filter((d) => d.ownerId === member.id && d.stage === "won" && inRange(d.wonAt, istMonthStart(now()), now())).reduce((s, d) => s + d.value, 0),
          }))
          .sort((a, b) => b.won - a.won),
      };
    },
    () => ({
      rangeLabel: resolveRange(range).label,
      revenue: { value: 0, previous: 0, spark: [] },
      pipeline: { value: 0, previous: 0, activeDeals: 0, spark: [] },
      conversion: { value: 0, previous: 0, spark: [] },
      outstanding: { value: 0, previous: 0, overdue: 0, spark: [] },
      monthly: [],
      stages: [],
      funnel: [],
      topSource: null,
      outstandingInvoices: [],
      recentActivity: [],
      upcomingTasks: [],
      team: [],
    }),
  );
}

// ── Contacts ────────────────────────────────────────────────────────────────────────────

export interface ContactsData {
  contacts: ContactRow[];
  team: TeamMember[];
  companies: Company[];
  tags: string[];
}
export function listContacts(): Promise<ContactsData> {
  return query(
    () => ({
      contacts: db.contacts.map(toContactRow),
      team: db.team,
      companies: db.companies,
      tags: Array.from(new Set(db.contacts.flatMap((c) => c.tags))).sort(),
    }),
    () => ({ contacts: [], team: db.team, companies: db.companies, tags: [] }),
  );
}

export interface ContactDetail {
  contact: ContactRow;
  company: Company | null;
  deals: DealCard[];
  activities: ActivityItem[];
  documents: (DocumentFile & { uploadedByName: string })[];
  invoices: InvoiceRow[];
  tickets: Ticket[];
  owner: TeamMember | null;
  followers: TeamMember[];
  team: TeamMember[];
}
export function getContact(id: ID): Promise<ContactDetail> {
  return query(
    () => {
      const c = byId(db.contacts, id);
      if (!c) throw new ApiError("Contact not found", "not_found");
      return {
        contact: toContactRow(c),
        company: byId(db.companies, c.companyId),
        deals: db.deals.filter((d) => d.contactId === id).map(toDealCard),
        activities: db.activities
          .filter((a) => a.contactId === id)
          .sort((a, b) => Date.parse(b.at) - Date.parse(a.at))
          .map(toActivityItem),
        documents: db.documents
          .filter((d) => d.contactId === id)
          .sort((a, b) => Date.parse(b.at) - Date.parse(a.at))
          .map((d) => ({ ...d, uploadedByName: byId(db.team, d.uploadedById)?.name ?? "Someone" })),
        invoices: db.invoices
          .filter((i) => i.contactId === id)
          .sort((a, b) => Date.parse(b.issueDate) - Date.parse(a.issueDate))
          .map(toInvoiceRow),
        tickets: db.tickets.filter((t) => t.contactId === id).sort((a, b) => Date.parse(b.updatedAt) - Date.parse(a.updatedAt)),
        owner: byId(db.team, c.ownerId),
        followers: c.followerIds.map((f) => byId(db.team, f)).filter((m): m is TeamMember => !!m),
        team: db.team,
      };
    },
    () => {
      const c = byId(db.contacts, id);
      if (!c) throw new ApiError("Contact not found", "not_found");
      return {
        contact: { ...toContactRow(c), lastActivityAt: null, aiSummary: null },
        company: byId(db.companies, c.companyId),
        deals: [],
        activities: [],
        documents: [],
        invoices: [],
        tickets: [],
        owner: byId(db.team, c.ownerId),
        followers: [],
        team: db.team,
      };
    },
  );
}

export type ContactPatch = Partial<Pick<Contact, "name" | "email" | "phone" | "city" | "leadSource" | "ownerId" | "status" | "tags" | "jobTitle" | "companyId">>;

export function updateContact(id: ID, patch: ContactPatch) {
  return mutate(() => {
    const c = byId(db.contacts, id);
    if (!c) throw new ApiError("Contact not found", "not_found");
    Object.assign(c, patch);
    return toContactRow(c);
  });
}

export function bulkUpdateContacts(ids: ID[], patch: ContactPatch | { addTag: string }) {
  return mutate(() => {
    const previous = db.contacts.filter((c) => ids.includes(c.id)).map((c) => ({ id: c.id, ownerId: c.ownerId, status: c.status, tags: [...c.tags] }));
    db.contacts.forEach((c) => {
      if (!ids.includes(c.id)) return;
      if ("addTag" in patch) {
        if (!c.tags.includes(patch.addTag)) c.tags.push(patch.addTag);
      } else Object.assign(c, patch);
    });
    return previous;
  });
}

export function restoreContactFields(previous: { id: ID; ownerId: ID; status: ContactStatus; tags: string[] }[]) {
  return mutate(() => {
    previous.forEach((p) => {
      const c = byId(db.contacts, p.id);
      if (c) Object.assign(c, { ownerId: p.ownerId, status: p.status, tags: p.tags });
    });
    return true;
  });
}

export interface NewContactInput {
  firstName: string;
  lastName: string;
  email: string;
  phone: string;
  companyId: ID | null;
  jobTitle: string;
  city: string;
  leadSource: LeadSource;
  ownerId: ID;
  status: ContactStatus;
}
export function createContact(input: NewContactInput) {
  return mutate(() => {
    if (db.contacts.some((c) => c.email.toLowerCase() === input.email.toLowerCase())) {
      throw new ApiError("A contact with this email already exists", "validation");
    }
    const c: Contact = {
      id: newId("c"),
      name: `${input.firstName.trim()} ${input.lastName.trim()}`.trim(),
      email: input.email.trim(),
      phone: input.phone.replace(/\D/g, ""),
      companyId: input.companyId,
      jobTitle: input.jobTitle.trim() || null,
      city: input.city.trim() || null,
      leadSource: input.leadSource,
      ownerId: input.ownerId,
      followerIds: [],
      status: input.status,
      tags: [],
      createdAt: new Date().toISOString(),
      lastActivityAt: null,
      aiSummary: null,
    };
    db.contacts.unshift(c);
    return toContactRow(c);
  });
}

export function deleteContacts(ids: ID[]) {
  return mutate(() => {
    const removed: { contact: Contact; index: number }[] = [];
    ids.forEach((id) => {
      const index = db.contacts.findIndex((c) => c.id === id);
      if (index >= 0) removed.push({ contact: db.contacts[index], index });
    });
    removed.sort((a, b) => b.index - a.index).forEach((r) => db.contacts.splice(r.index, 1));
    return removed;
  });
}
export function restoreContacts(removed: { contact: Contact; index: number }[]) {
  return mutate(() => {
    [...removed].sort((a, b) => a.index - b.index).forEach((r) => db.contacts.splice(r.index, 0, r.contact));
    return true;
  });
}

export function addActivity(contactId: ID, type: ActivityType, body: string) {
  return mutate(() => {
    const titles: Partial<Record<ActivityType, string>> = { note: "Note added", call: "Call logged", meeting: "Meeting logged", email: "Email logged", whatsapp: "WhatsApp message logged" };
    const a: Activity = { id: newId("a"), contactId, type, title: titles[type] ?? "Activity logged", body, actorId: db.CURRENT_USER_ID, at: new Date().toISOString() };
    db.activities.unshift(a);
    const c = byId(db.contacts, contactId);
    if (c) c.lastActivityAt = a.at;
    return toActivityItem(a);
  });
}

export function uploadDocuments(contactId: ID, files: { name: string; size: number }[]) {
  return mutate(() => {
    const docs = files.map((f) => ({ id: newId("doc"), contactId, name: f.name, size: f.size, uploadedById: db.CURRENT_USER_ID, at: new Date().toISOString() }));
    db.documents.unshift(...docs);
    return docs;
  });
}

export function regenerateSummary(contactId: ID) {
  return mutate(() => {
    const c = byId(db.contacts, contactId);
    if (!c) throw new ApiError("Contact not found", "not_found");
    const recent = db.activities.filter((a) => a.contactId === contactId).slice(0, 3);
    c.aiSummary = `${c.name.split(" ")[0]} has ${recent.length ? `${recent.length} recent touchpoints, most recently a ${recent[0].type === "whatsapp" ? "WhatsApp message" : recent[0].type}` : "no recent touchpoints"}. Status is ${c.status.toLowerCase()}. Suggested next step: confirm requirements and share a GST-ready quotation.`;
    return c.aiSummary;
  });
}

// ── Deals / pipeline ────────────────────────────────────────────────────────────────────

export interface PipelineData {
  deals: DealCard[];
  team: TeamMember[];
}
export function listDeals(pipeline: Pipeline): Promise<PipelineData> {
  return query(
    () => ({ deals: db.deals.filter((d) => d.pipeline === pipeline).sort((a, b) => a.order - b.order).map(toDealCard), team: db.team }),
    () => ({ deals: [], team: db.team }),
  );
}

export interface MoveDealExtra {
  value?: number;
  closeDate?: string;
  lostReason?: string;
  lostNote?: string;
}
/** Moves a deal to `stage` at position `index`, renumbering both columns. */
export function moveDeal(id: ID, stage: DealStage, index: number, extra: MoveDealExtra = {}) {
  return mutate(() => {
    const deal = byId(db.deals, id);
    if (!deal) throw new ApiError("Deal not found", "not_found");
    const from = deal.stage;
    const column = db.deals.filter((d) => d.pipeline === deal.pipeline && d.stage === stage && d.id !== id).sort((a, b) => a.order - b.order);
    column.splice(Math.max(0, Math.min(index, column.length)), 0, deal);
    deal.stage = stage;
    column.forEach((d, i) => (d.order = i));
    if (from !== stage) {
      db.deals
        .filter((d) => d.pipeline === deal.pipeline && d.stage === from)
        .sort((a, b) => a.order - b.order)
        .forEach((d, i) => (d.order = i));
    }
    if (extra.value !== undefined) deal.value = extra.value;
    if (extra.closeDate) deal.closeDate = extra.closeDate;
    if (stage === "won") deal.wonAt = new Date().toISOString();
    if (stage === "lost") {
      deal.lostReason = extra.lostReason ?? null;
      deal.lostNote = extra.lostNote ?? null;
    }
    return toDealCard(deal);
  });
}

export interface NewDealInput {
  name: string;
  contactId: ID;
  value: number;
  stage: DealStage;
  priority: Priority;
  closeDate: string;
  ownerId: ID;
  pipeline: Pipeline;
}
export function createDeal(input: NewDealInput) {
  return mutate(() => {
    const contact = byId(db.contacts, input.contactId);
    db.deals.filter((d) => d.pipeline === input.pipeline && d.stage === input.stage).forEach((d) => (d.order += 1));
    const deal: Deal = {
      id: newId("d"),
      ...input,
      companyId: contact?.companyId ?? null,
      order: 0,
      createdAt: new Date().toISOString(),
      wonAt: input.stage === "won" ? new Date().toISOString() : null,
      lostReason: null,
      lostNote: null,
    };
    db.deals.push(deal);
    return toDealCard(deal);
  });
}

export function weightedForecast(deals: Deal[]) {
  return deals.filter((d) => d.stage !== "won" && d.stage !== "lost").reduce((s, d) => s + d.value * DEAL_STAGE_PROBABILITY[d.stage], 0);
}

// ── Finance ─────────────────────────────────────────────────────────────────────────────

export interface FinanceData {
  rangeLabel: string;
  revenue: Kpi;
  expenses: Kpi;
  outstanding: Kpi;
  overdue: Kpi & { count: number };
  monthly: { month: string; revenue: number; expenses: number; profit: number }[];
  ageing: { bucket: string; amount: number; count: number }[];
  invoices: InvoiceRow[];
  payments: PaymentRow[];
}

function expensesIn(start: number, end: number) {
  // Spread each month's expenses evenly over its days.
  return db.monthlyExpenses.reduce((s, m) => {
    const ms = Date.parse(m.month);
    const me = istMonthStart(ms + 2 * DAY, 1);
    const overlap = Math.max(0, Math.min(end, me) - Math.max(start, ms));
    const isCurrent = me > now();
    const len = (isCurrent ? now() : me) - ms;
    return s + (len > 0 ? (m.amount * Math.min(overlap, len)) / len : 0);
  }, 0);
}

export function getFinance(range: DateRange): Promise<FinanceData> {
  return query(
    () => {
      const r = resolveRange(range);
      const rows = db.invoices.map(toInvoiceRow).sort((a, b) => Date.parse(b.issueDate) - Date.parse(a.issueDate));
      const open = rows.filter((i) => i.balance > 0 && i.status !== "Draft" && i.status !== "Cancelled");
      const overdueRows = open.filter((i) => i.isOverdue);
      const ageingBuckets = [
        { bucket: "Not yet due", min: -Infinity, max: -1 },
        { bucket: "1–30 days", min: 1, max: 30 },
        { bucket: "31–60 days", min: 31, max: 60 },
        { bucket: "61–90 days", min: 61, max: 90 },
        { bucket: "90+ days", min: 91, max: Infinity },
      ];
      const t = now();
      return {
        rangeLabel: r.label,
        revenue: { value: sumPayments(r.start, r.end), previous: sumPayments(r.prevStart, r.prevEnd), spark: sparkline(r.start, r.end, sumPayments) },
        expenses: { value: Math.round(expensesIn(r.start, r.end)), previous: Math.round(expensesIn(r.prevStart, r.prevEnd)), spark: [] },
        outstanding: { value: open.reduce((s, i) => s + i.balance, 0), previous: outstandingAt(r.prevEnd), spark: [] },
        overdue: {
          value: overdueRows.reduce((s, i) => s + i.balance, 0),
          previous: db.invoices
            .filter((i) => i.status !== "Draft" && i.status !== "Cancelled" && Date.parse(i.dueDate) < r.prevEnd)
            .reduce((s, i) => s + Math.max(0, invoiceTotals(i).total - db.payments.filter((p) => p.invoiceId === i.id && Date.parse(p.date) <= r.prevEnd).reduce((a, p) => a + p.amount, 0)), 0),
          count: overdueRows.length,
          spark: [],
        },
        monthly: monthlyFinance(12),
        ageing: ageingBuckets.map((b) => {
          const items = open.filter((i) => {
            const age = i.isOverdue ? istDayDiff(i.dueDate, t) : -1;
            return age >= b.min && age <= b.max;
          });
          return { bucket: b.bucket, amount: items.reduce((s, i) => s + i.balance, 0), count: items.length };
        }),
        invoices: rows,
        payments: db.payments
          .slice()
          .sort((a, b) => Date.parse(b.date) - Date.parse(a.date))
          .map(toPaymentRow),
      };
    },
    () => ({
      rangeLabel: resolveRange(range).label,
      revenue: { value: 0, previous: 0, spark: [] },
      expenses: { value: 0, previous: 0, spark: [] },
      outstanding: { value: 0, previous: 0, spark: [] },
      overdue: { value: 0, previous: 0, count: 0, spark: [] },
      monthly: [],
      ageing: [],
      invoices: [],
      payments: [],
    }),
  );
}

export interface InvoiceDetail {
  invoice: InvoiceRow;
  payments: PaymentRow[];
  company: Company | null;
  contact: Contact | null;
}
export function getInvoice(id: ID): Promise<InvoiceDetail> {
  return query(
    () => {
      const inv = byId(db.invoices, id);
      if (!inv) throw new ApiError("Invoice not found", "not_found");
      return {
        invoice: toInvoiceRow(inv),
        payments: db.payments.filter((p) => p.invoiceId === id).sort((a, b) => Date.parse(a.date) - Date.parse(b.date)).map(toPaymentRow),
        company: byId(db.companies, inv.companyId),
        contact: byId(db.contacts, inv.contactId),
      };
    },
    () => {
      const inv = byId(db.invoices, id);
      if (!inv) throw new ApiError("Invoice not found", "not_found");
      return { invoice: toInvoiceRow(inv), payments: [], company: byId(db.companies, inv.companyId), contact: byId(db.contacts, inv.contactId) };
    },
  );
}

export interface RecordPaymentInput {
  invoiceId: ID;
  amount: number;
  method: PaymentMethod;
  reference: string;
  date: string;
}
export function recordPayment(input: RecordPaymentInput) {
  return mutate(() => {
    const inv = byId(db.invoices, input.invoiceId);
    if (!inv) throw new ApiError("Invoice not found", "not_found");
    const { total } = invoiceTotals(inv);
    const p: Payment = { id: newId("p"), invoiceId: inv.id, contactId: inv.contactId, date: input.date, method: input.method, reference: input.reference, amount: input.amount };
    db.payments.push(p);
    inv.paid = Math.round((inv.paid + input.amount) * 100) / 100;
    inv.status = inv.paid >= total - 0.005 ? "Paid" : "Partially paid";
    return toPaymentRow(p);
  });
}

function nextInvoiceNumber(year: number) {
  const prefix = `INV-${year}-`;
  const max = db.invoices.reduce((m, i) => (i.number.startsWith(prefix) ? Math.max(m, Number(i.number.slice(prefix.length)) || 0) : m), 0);
  return `${prefix}${String(max + 1).padStart(4, "0")}`;
}

export interface NewInvoiceInput {
  contactId: ID;
  issueDate: string;
  dueDate: string;
  items: LineItem[];
  send: boolean;
}
export function createInvoice(input: NewInvoiceInput) {
  return mutate(() => {
    const contact = byId(db.contacts, input.contactId);
    const company = byId(db.companies, contact?.companyId);
    const year = new Date(Date.parse(input.issueDate) + 5.5 * HOUR).getUTCFullYear();
    const inv: Invoice = {
      id: newId("inv"),
      number: nextInvoiceNumber(year),
      contactId: input.contactId,
      companyId: company?.id ?? null,
      issueDate: input.issueDate,
      dueDate: input.dueDate,
      items: input.items,
      intraState: (company?.state ?? db.TENANT_STATE) === db.TENANT_STATE,
      status: input.send ? "Sent" : "Draft",
      paid: 0,
      sentAt: input.send ? new Date().toISOString() : null,
    };
    db.invoices.push(inv);
    return toInvoiceRow(inv);
  });
}

export function setInvoiceStatus(id: ID, status: InvoiceStatus) {
  return mutate(() => {
    const inv = byId(db.invoices, id);
    if (!inv) throw new ApiError("Invoice not found", "not_found");
    const previous = inv.status;
    inv.status = status;
    if (status === "Sent" && !inv.sentAt) inv.sentAt = new Date().toISOString();
    return { invoice: toInvoiceRow(inv), previous };
  });
}

export function duplicateInvoice(id: ID) {
  return mutate(() => {
    const inv = byId(db.invoices, id);
    if (!inv) throw new ApiError("Invoice not found", "not_found");
    const issue = new Date().toISOString();
    const copy: Invoice = {
      ...structuredClone(inv),
      id: newId("inv"),
      number: nextInvoiceNumber(new Date(Date.now() + 5.5 * HOUR).getUTCFullYear()),
      issueDate: issue,
      dueDate: new Date(Date.now() + 15 * DAY).toISOString(),
      status: "Draft",
      paid: 0,
      sentAt: null,
    };
    db.invoices.push(copy);
    return toInvoiceRow(copy);
  });
}

export function sendReminder(id: ID, channel: "whatsapp" | "email") {
  return mutate(() => {
    const inv = byId(db.invoices, id);
    if (!inv) throw new ApiError("Invoice not found", "not_found");
    const contact = byId(db.contacts, inv.contactId);
    db.activities.unshift({
      id: newId("a"),
      contactId: inv.contactId,
      type: channel === "whatsapp" ? "whatsapp" : "email",
      title: `Payment reminder for ${inv.number}`,
      body: null,
      actorId: db.CURRENT_USER_ID,
      at: new Date().toISOString(),
    });
    return { to: contact?.name ?? "the customer" };
  });
}

// ── Companies ───────────────────────────────────────────────────────────────────────────

export interface CompanyRow extends Company {
  contacts: number;
  openDeals: number;
  pipelineValue: number;
  outstanding: number;
}
export function listCompanies(): Promise<CompanyRow[]> {
  return query(
    () =>
      db.companies
        .map((c) => {
          const deals = db.deals.filter((d) => d.companyId === c.id && d.stage !== "won" && d.stage !== "lost");
          return {
            ...c,
            contacts: db.contacts.filter((x) => x.companyId === c.id).length,
            openDeals: deals.length,
            pipelineValue: deals.reduce((s, d) => s + d.value, 0),
            outstanding: db.invoices.filter((i) => i.companyId === c.id && i.status !== "Draft").reduce((s, i) => s + invoiceTotals(i).balance, 0),
          };
        })
        .sort((a, b) => a.name.localeCompare(b.name)),
    () => [],
  );
}

// ── Tasks ───────────────────────────────────────────────────────────────────────────────

export function listTasks(): Promise<TaskItem[]> {
  return query(
    () => db.tasks.slice().sort((a, b) => Number(a.done) - Number(b.done) || Date.parse(a.dueAt) - Date.parse(b.dueAt)).map(toTaskItem),
    () => [],
  );
}
export function setTaskDone(id: ID, done: boolean) {
  return mutate(() => {
    const t = byId(db.tasks, id);
    if (!t) throw new ApiError("Task not found", "not_found");
    t.done = done;
    return toTaskItem(t);
  });
}
export function createTask(input: { title: string; dueAt: string; contactId: ID | null; assigneeId: ID }) {
  return mutate(() => {
    const t: Task = { id: newId("t"), ...input, done: false };
    db.tasks.push(t);
    return toTaskItem(t);
  });
}

// ── Notifications ───────────────────────────────────────────────────────────────────────

export function listNotifications(): Promise<AppNotification[]> {
  return query(
    () => db.notifications.slice().sort((a, b) => Date.parse(b.at) - Date.parse(a.at)),
    () => [],
  );
}
export function markNotificationsRead(ids?: ID[]) {
  return mutate(() => {
    db.notifications.forEach((n) => {
      if (!ids || ids.includes(n.id)) n.read = true;
    });
    return true;
  });
}

// ── Global search (command palette) ─────────────────────────────────────────────────────

export interface SearchResults {
  contacts: ContactRow[];
  deals: DealCard[];
  invoices: InvoiceRow[];
}
export async function search(term: string): Promise<SearchResults> {
  await sleep(120);
  const q = term.trim().toLowerCase();
  if (!q) return { contacts: [], deals: [], invoices: [] };
  const digits = q.replace(/\D/g, "");
  return structuredClone({
    contacts: db.contacts
      .filter((c) => c.name.toLowerCase().includes(q) || c.email.toLowerCase().includes(q) || (digits.length >= 4 && c.phone.includes(digits)))
      .slice(0, 5)
      .map(toContactRow),
    deals: db.deals.filter((d) => d.name.toLowerCase().includes(q)).slice(0, 4).map(toDealCard),
    invoices: db.invoices
      .filter((i) => i.number.toLowerCase().includes(q) || (byId(db.contacts, i.contactId)?.name.toLowerCase().includes(q) ?? false))
      .slice(0, 4)
      .map(toInvoiceRow),
  });
}

/** Lightweight lookups for forms (no latency, no QA overrides). */
export function contactOptions() {
  return db.contacts.map((c) => ({ id: c.id, name: c.name, companyName: byId(db.companies, c.companyId)?.name ?? null }));
}
export function companyOptions() {
  return db.companies.map((c) => ({ id: c.id, name: c.name }));
}

export const demoNow = NOW;
