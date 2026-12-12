/**
 * Sample-data backend (NEXT_PUBLIC_DATA_MODE=mock): the demo site and design QA run on it.
 * Every function is async, adds realistic latency and reads/mutates the in-memory seed.
 * It is never bundled into a live build: next.config.ts aliases `@nexora/backend` to the live
 * backend when NEXT_PUBLIC_DATA_MODE=live, and CI checks the live bundle for seed code.
 *
 * QA overrides (development only, read from the page URL):
 *   ?state=loading    queries never resolve (skeletons)
 *   ?state=empty      queries resolve with no data (empty states)
 *   ?state=error      queries reject (error states)
 *   ?state=forbidden  queries reject with a permission error
 *   ?fail=1           mutations reject (rollback / error toasts)
 */
import * as db from "@/lib/mock/seed";
import {
  CONTACT_STATUSES,
  invoiceTotals,
  type Activity,
  type ActivityType,
  type Contact,
  type Deal,
  type DealStage,
  type ID,
  type Invoice,
  type InvoiceStatus,
  type LeadSource,
  type Payment,
  type Pipeline,
  type Task,
  type TeamMember,
  type AppNotification,
} from "@/lib/types";
import { istDayDiff } from "@/lib/format";
import { ApiError, DAY, emitChange, HOUR, istMonthStart, resolveRange } from "@/lib/api-core";
import type {
  ActivityItem,
  Backend,
  CompanyRow,
  ContactDetail,
  ContactFieldsSnapshot,
  ContactPatch,
  ContactFacets,
  ContactQuery,
  ContactRow,
  CompanyQuery,
  DashboardData,
  DuplicatePolicy,
  ExportResult,
  ImportField,
  ImportJob,
  ImportPreview,
  Page,
  PageQuery,
  RecordOption,
  DateRange,
  DealCard,
  FinanceData,
  InvoiceDetail,
  InvoiceRow,
  MoveDealExtra,
  NewContactInput,
  NewDealInput,
  NewInvoiceInput,
  NewTaskInput,
  PaymentRow,
  PipelineData,
  RecordPaymentInput,
  RemovedContact,
  SearchResults,
  TaskItem,
} from "@/lib/api-contract";
import { parseCsv } from "@/lib/csv";
import { sleep } from "@/lib/utils";

// ── Errors and QA overrides ─────────────────────────────────────────────────────────────

type QaState = "loading" | "empty" | "error" | "forbidden" | null;

function qaParam(name: string): string | null {
  if (typeof window === "undefined") return null;
  return new URLSearchParams(window.location.search).get(name);
}
function qaState(): QaState {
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

// ── Lookups ─────────────────────────────────────────────────────────────────────────────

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


const inRange = (iso: string | null, start: number, end: number) => {
  if (!iso) return false;
  const t = Date.parse(iso);
  return t >= start && t <= end;
};

// ── View models ─────────────────────────────────────────────────────────────────────────

function toContactRow(c: Contact): ContactRow {
  return { ...c, companyName: byId(db.companies, c.companyId)?.name ?? null, ownerName: byId(db.team, c.ownerId)?.name ?? "Unassigned" };
}

function toDealCard(d: Deal): DealCard {
  return {
    ...d,
    companyName: byId(db.companies, d.companyId)?.name ?? null,
    contactName: byId(db.contacts, d.contactId)?.name ?? "Unknown contact",
    ownerName: byId(db.team, d.ownerId)?.name ?? "Unassigned",
  };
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

function toPaymentRow(p: Payment): PaymentRow {
  return { ...p, customerName: byId(db.contacts, p.contactId)?.name ?? "Unknown", invoiceNumber: byId(db.invoices, p.invoiceId)?.number ?? "—" };
}

function toActivityItem(a: Activity): ActivityItem {
  return { ...a, actorName: byId(db.team, a.actorId)?.name ?? "Someone", contactName: byId(db.contacts, a.contactId)?.name ?? "Unknown" };
}

function toTaskItem(t: Task): TaskItem {
  return { ...t, contactName: byId(db.contacts, t.contactId)?.name ?? null, assigneeName: byId(db.team, t.assigneeId)?.name ?? "Unassigned" };
}

// ── Dashboard ───────────────────────────────────────────────────────────────────────────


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

const DAY_MS = 86_400_000;

/** Sorts and pages rows the way the API does (stable: ties keep their order). */
function pageOf<T>(rows: T[], q: PageQuery, sortKeys: Record<string, (row: T) => string | number>, fallback: (a: T, b: T) => number): Page<T> {
  const key = q.sort ? sortKeys[q.sort.id] : undefined;
  const sorted = rows.slice();
  if (key && q.sort) {
    const dir = q.sort.desc ? -1 : 1;
    sorted.sort((a, b) => {
      const x = key(a);
      const y = key(b);
      return (typeof x === "number" && typeof y === "number" ? x - y : String(x).localeCompare(String(y))) * dir;
    });
  } else sorted.sort(fallback);
  return { rows: sorted.slice(q.page * q.pageSize, (q.page + 1) * q.pageSize), total: sorted.length, capped: false };
}

function matchesActivity(c: Contact, bucket: string, at: number) {
  if (bucket === "none") return !c.lastActivityAt;
  if (!c.lastActivityAt) return false;
  const age = at - Date.parse(c.lastActivityAt);
  if (bucket === "today") return age < DAY_MS;
  if (bucket === "7d") return age < 7 * DAY_MS;
  if (bucket === "30d") return age < 30 * DAY_MS;
  return age >= 30 * DAY_MS;
}

function filterContacts(q: ContactQuery): ContactRow[] {
  const at = now();
  const s = q.q.trim().toLowerCase();
  const digits = s.replace(/\D/g, "");
  return db.contacts.map(toContactRow).filter((c) => {
    if (q.view === "mine" && c.ownerId !== db.CURRENT_USER_ID) return false;
    if (q.view === "new" && at - Date.parse(c.createdAt) > 7 * DAY_MS) return false;
    if (q.view === "hot" && !c.tags.includes("Hot")) return false;
    if (s) {
      const hay = `${c.name} ${c.email} ${c.companyName ?? ""}`.toLowerCase();
      if (!hay.includes(s) && !(digits.length >= 3 && c.phone.includes(digits))) return false;
    }
    if (q.statuses.length && !q.statuses.includes(c.status)) return false;
    if (q.owners.length && !q.owners.includes(c.ownerId)) return false;
    if (q.sources.length && !q.sources.includes(c.leadSource)) return false;
    if (q.activity.length && !q.activity.some((a) => matchesActivity(c, a, at))) return false;
    if (q.tags.length && !q.tags.some((t) => c.tags.includes(t))) return false;
    if (q.cities.length && !(c.city && q.cities.includes(c.city))) return false;
    if (q.companies.length && !(c.companyId && q.companies.includes(c.companyId))) return false;
    if (q.createdDays && at - Date.parse(c.createdAt) > q.createdDays * DAY_MS) return false;
    return true;
  });
}

const CONTACT_SORTS: Record<string, (c: ContactRow) => string | number> = {
  name: (c) => c.name,
  company: (c) => c.companyName ?? "",
  leadSource: (c) => c.leadSource,
  owner: (c) => c.ownerName,
  status: (c) => CONTACT_STATUSES.indexOf(c.status),
  lastActivity: (c) => (c.lastActivityAt ? Date.parse(c.lastActivityAt) : 0),
  created: (c) => Date.parse(c.createdAt),
};

export function queryContacts(q: ContactQuery): Promise<Page<ContactRow>> {
  return query(
    () => pageOf(filterContacts(q), q, CONTACT_SORTS, (a, b) => Date.parse(b.createdAt) - Date.parse(a.createdAt)),
    () => ({ rows: [], total: 0, capped: false }),
  );
}

export function contactFacets(): Promise<ContactFacets> {
  return query(
    () => {
      const at = now();
      return {
        team: db.team,
        tags: Array.from(new Set(db.contacts.flatMap((c) => c.tags))).sort(),
        cities: Array.from(new Set(db.contacts.map((c) => c.city).filter((c): c is string => !!c))).sort(),
        companies: db.companies.map((c) => ({ id: c.id, name: c.name })).sort((a, b) => a.name.localeCompare(b.name)),
        counts: {
          all: db.contacts.length,
          mine: db.contacts.filter((c) => c.ownerId === db.CURRENT_USER_ID).length,
          new: db.contacts.filter((c) => at - Date.parse(c.createdAt) <= 7 * DAY_MS).length,
          hot: db.contacts.filter((c) => c.tags.includes("Hot")).length,
        },
      };
    },
    () => ({ team: db.team, tags: [], cities: [], companies: [], counts: { all: 0, mine: 0, new: 0, hot: 0 } }),
  );
}

/** The sample data is small, so every export downloads at once. */
export function exportContacts(q: ContactQuery, ids: ID[] | null): Promise<ExportResult> {
  return mutate(() => {
    const rows = ids ? db.contacts.filter((c) => ids.includes(c.id)).map(toContactRow) : filterContacts(q);
    return { kind: "download" as const, rows };
  });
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

export function restoreContactFields(previous: ContactFieldsSnapshot[]) {
  return mutate(() => {
    previous.forEach((p) => {
      const c = byId(db.contacts, p.id);
      if (c) Object.assign(c, { ownerId: p.ownerId, status: p.status, tags: p.tags });
    });
    return true;
  });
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
    const removed: RemovedContact[] = [];
    ids.forEach((id) => {
      const index = db.contacts.findIndex((c) => c.id === id);
      if (index >= 0) removed.push({ contact: db.contacts[index], index });
    });
    removed.sort((a, b) => b.index - a.index).forEach((r) => db.contacts.splice(r.index, 1));
    return removed;
  });
}
export function restoreContacts(removed: RemovedContact[]) {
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

export function uploadDocuments(contactId: ID, files: File[]) {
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

export function listDeals(pipeline: Pipeline): Promise<PipelineData> {
  return query(
    () => ({ deals: db.deals.filter((d) => d.pipeline === pipeline).sort((a, b) => a.order - b.order).map(toDealCard), team: db.team }),
    () => ({ deals: [], team: db.team }),
  );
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


// ── Finance ─────────────────────────────────────────────────────────────────────────────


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

function toCompanyRow(c: (typeof db.companies)[number]): CompanyRow {
  const deals = db.deals.filter((d) => d.companyId === c.id && d.stage !== "won" && d.stage !== "lost");
  return {
    ...c,
    contacts: db.contacts.filter((x) => x.companyId === c.id).length,
    openDeals: deals.length,
    pipelineValue: deals.reduce((s, d) => s + d.value, 0),
    outstanding: db.invoices.filter((i) => i.companyId === c.id && i.status !== "Draft").reduce((s, i) => s + invoiceTotals(i).balance, 0),
  };
}

const COMPANY_SORTS: Record<string, (c: CompanyRow) => string | number> = {
  name: (c) => c.name,
  industry: (c) => c.industry,
  city: (c) => c.city,
  contacts: (c) => c.contacts,
  deals: (c) => c.openDeals,
  pipeline: (c) => c.pipelineValue,
  outstanding: (c) => c.outstanding,
};

export function queryCompanies(q: CompanyQuery): Promise<Page<CompanyRow>> {
  return query(
    () => {
      const s = q.q.trim().toLowerCase();
      const rows = db.companies
        .filter((c) => (q.highlight ? c.id === q.highlight : true) && (!s || `${c.name} ${c.city} ${c.industry} ${c.gstin}`.toLowerCase().includes(s)))
        .map(toCompanyRow);
      return pageOf(rows, q, COMPANY_SORTS, (a, b) => a.name.localeCompare(b.name));
    },
    () => ({ rows: [], total: 0, capped: false }),
  );
}

// ── Imports (contacts) ──────────────────────────────────────────────────────────────────
// The sample backend reads the CSV in the browser and creates the contacts at once; the
// live API stores the file, checks it and runs the import as a queued job.

const IMPORT_FIELDS: ImportField[] = [
  { key: "first_name", label: "First name", required: true },
  { key: "last_name", label: "Last name", required: false },
  { key: "name", label: "Full name", required: false },
  { key: "email", label: "Email", required: false },
  { key: "phone", label: "Phone", required: false },
  { key: "company", label: "Company", required: false },
  { key: "job_title", label: "Job title", required: false },
  { key: "city", label: "City", required: false },
  { key: "source", label: "Source", required: false },
  { key: "status", label: "Status", required: false },
  { key: "tags", label: "Tags", required: false },
];
const IMPORT_SYNONYMS: Record<string, string[]> = {
  first_name: ["first", "firstname", "given name"],
  last_name: ["last", "lastname", "surname", "family name"],
  name: ["full name", "contact name", "customer name"],
  email: ["email address", "e mail", "mail"],
  phone: ["mobile", "phone number", "mobile number", "contact number", "whatsapp"],
  company: ["company name", "organisation", "organization", "account"],
  job_title: ["title", "designation", "role"],
  source: ["lead source"],
};
const MAX_IMPORT_ROWS = 50_000;

interface SampleImport {
  job: ImportJob;
  rows: string[][];
  policy: DuplicatePolicy;
  createdIds: ID[];
  failures: { row: number; error: string }[];
}
const imports = new Map<ID, SampleImport>();

const normaliseHeader = (v: string) => v.toLowerCase().replace(/[^a-z0-9 ]+/g, " ").replace(/\s+/g, " ").trim();

function suggestMapping(columns: string[]) {
  const taken = new Set<string>();
  const mapping: Record<string, string | null> = {};
  for (const col of columns) {
    const norm = normaliseHeader(col);
    const field = IMPORT_FIELDS.find((f) => !taken.has(f.key) && [f.key.replace("_", " "), f.label, ...(IMPORT_SYNONYMS[f.key] ?? [])].map(normaliseHeader).includes(norm));
    if (field) taken.add(field.key);
    mapping[col] = field?.key ?? null;
  }
  return mapping;
}

/** One file row → contact values, or the reason it can't be imported. */
function readImportRow(imp: SampleImport, cells: string[]): { values: Record<string, string>; error: string | null } {
  const values: Record<string, string> = {};
  imp.job.columns.forEach((col, i) => {
    const key = imp.job.mapping[col];
    if (key && (cells[i] ?? "").trim()) values[key] = cells[i].trim();
  });
  if (!values.first_name && values.name) {
    const [first, ...rest] = values.name.split(/\s+/);
    values.first_name = first;
    if (!values.last_name && rest.length) values.last_name = rest.join(" ");
  }
  delete values.name;
  if (!values.first_name) return { values, error: "First name is missing" };
  if (values.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(values.email)) return { values, error: "Email is not valid" };
  if (!values.email && !values.phone) return { values, error: "Needs an email or a phone number" };
  return { values, error: null };
}

const existingContact = (v: Record<string, string>) =>
  db.contacts.find((c) => (v.email && c.email.toLowerCase() === v.email.toLowerCase()) || (v.phone && c.phone && c.phone === v.phone.replace(/\D/g, "").slice(-10)));

function getSampleImport(id: ID) {
  const imp = imports.get(id);
  if (!imp) throw new ApiError("Import not found", "not_found");
  return imp;
}

export function startImport(file: File) {
  return file.text().then((text) =>
    mutate(() => {
      if (!/\.csv$/i.test(file.name)) throw new ApiError("Choose a .csv file.", "validation", { fields: { file: ["Choose a .csv file."] } });
      const [header, ...rows] = parseCsv(text);
      if (!header?.length) throw new ApiError("The file has no header row.", "validation", { fields: { file: ["The file has no header row."] } });
      if (rows.length > MAX_IMPORT_ROWS) throw new ApiError("A file can hold up to 50,000 rows.", "validation", { fields: { file: ["A file can hold up to 50,000 rows."] } });
      const columns = header.map((h, i) => h.trim() || `Column ${i + 1}`);
      const job: ImportJob = {
        id: newId("imp"),
        status: "uploaded",
        columns,
        sample: rows.slice(0, 5),
        mapping: suggestMapping(columns),
        fields: IMPORT_FIELDS,
        totalRows: rows.length,
        processedRows: 0,
        created: 0,
        updated: 0,
        skipped: 0,
        failed: 0,
        hasReport: false,
        canUndo: false,
        error: null,
      };
      imports.set(job.id, { job, rows, policy: "skip", createdIds: [], failures: [] });
      return job;
    }),
  );
}

export function previewImport(id: ID, mapping: Record<string, string | null>, policy: DuplicatePolicy): Promise<ImportPreview> {
  return mutate(() => {
    const imp = getSampleImport(id);
    const mapped = new Set(Object.values(mapping));
    if (!mapped.has("first_name") && !mapped.has("name")) throw new ApiError("Map a column to First name.", "validation", { fields: { mapping: ["Map a column to First name."] } });
    imp.job.mapping = mapping;
    imp.policy = policy;
    const seen = new Set<string>();
    let valid = 0;
    let invalid = 0;
    let duplicatesInFile = 0;
    let existing = 0;
    const rows: ImportPreview["rows"] = [];
    imp.rows.forEach((cells, i) => {
      const { values, error } = readImportRow(imp, cells);
      if (error) invalid++;
      else {
        valid++;
        const key = (values.email ?? values.phone ?? "").toLowerCase();
        if (seen.has(key)) duplicatesInFile++;
        seen.add(key);
        if (existingContact(values)) existing++;
      }
      if (i < 20) rows.push({ row: i + 2, values, error });
    });
    return { valid, invalid, duplicatesInFile, existing, rows };
  });
}

export function runImport(id: ID) {
  return mutate(() => {
    const imp = getSampleImport(id);
    const job = imp.job;
    const seen = new Set<string>();
    imp.rows.forEach((cells, i) => {
      const { values, error } = readImportRow(imp, cells);
      if (error) {
        job.failed++;
        imp.failures.push({ row: i + 2, error });
        return;
      }
      const key = (values.email ?? values.phone ?? "").toLowerCase();
      const match = existingContact(values);
      if (seen.has(key) || (match && imp.policy === "skip")) {
        job.skipped++;
        seen.add(key);
        return;
      }
      seen.add(key);
      const name = `${values.first_name} ${values.last_name ?? ""}`.trim();
      const company = values.company ? db.companies.find((c) => c.name.toLowerCase() === values.company.toLowerCase()) : undefined;
      if (match && imp.policy === "update") {
        match.name = name;
        if (values.city) match.city = values.city;
        if (values.job_title) match.jobTitle = values.job_title;
        if (company) match.companyId = company.id;
        job.updated++;
        return;
      }
      const c: Contact = {
        id: newId("c"),
        name,
        email: values.email ?? "",
        phone: (values.phone ?? "").replace(/\D/g, "").slice(-10),
        companyId: company?.id ?? null,
        jobTitle: values.job_title ?? null,
        city: values.city ?? null,
        leadSource: "Import",
        ownerId: db.CURRENT_USER_ID,
        followerIds: [],
        status: ((CONTACT_STATUSES as readonly string[]).includes(values.status ?? "") ? values.status : "New") as Contact["status"],
        tags: values.tags ? values.tags.split(/[;,]/).map((t) => t.trim()).filter(Boolean) : [],
        createdAt: new Date().toISOString(),
        lastActivityAt: null,
        aiSummary: null,
      };
      db.contacts.unshift(c);
      imp.createdIds.push(c.id);
      job.created++;
    });
    job.processedRows = imp.rows.length;
    job.status = "completed";
    job.hasReport = imp.failures.length > 0;
    job.canUndo = imp.createdIds.length > 0;
    return job;
  });
}

export function getImport(id: ID): Promise<ImportJob> {
  return query(
    () => getSampleImport(id).job,
    () => getSampleImport(id).job,
  );
}

/** Undo removes only the contacts the import created (updates stay). */
export function undoImport(id: ID) {
  return mutate(() => {
    const imp = getSampleImport(id);
    const created = new Set(imp.createdIds);
    for (let i = db.contacts.length - 1; i >= 0; i--) if (created.has(db.contacts[i].id)) db.contacts.splice(i, 1);
    imp.createdIds = [];
    imp.job.status = "undone";
    imp.job.canUndo = false;
    return imp.job;
  });
}

export async function importReportUrl(id: ID): Promise<string> {
  const imp = getSampleImport(id);
  const lines = [["Row", "Error"], ...imp.failures.map((f) => [String(f.row), f.error])];
  const csv = lines.map((r) => r.map((v) => (/[",\n]/.test(v) ? `"${v.replace(/"/g, '""')}"` : v)).join(",")).join("\n");
  return URL.createObjectURL(new Blob([csv], { type: "text/csv;charset=utf-8" }));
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
export function createTask(input: NewTaskInput) {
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

/** Form pickers (D-024): recent records without a term, up to 20 matches with one. */
export async function lookupRecords(type: "contact" | "company", term: string, id?: ID): Promise<RecordOption[]> {
  await sleep(120);
  const q = term.trim().toLowerCase();
  if (type === "company") {
    return db.companies
      .filter((c) => (!id || c.id === id) && (!q || c.name.toLowerCase().includes(q)))
      .slice(0, 20)
      .map((c) => ({ id: c.id, name: c.name, detail: c.city || null }));
  }
  return db.contacts
    .filter((c) => (!id || c.id === id) && (!q || c.name.toLowerCase().includes(q) || c.email.toLowerCase().includes(q)))
    .slice(0, 20)
    .map((c) => ({ id: c.id, name: c.name, detail: byId(db.companies, c.companyId)?.name ?? null }));
}

const sampleBackend = {
  currentUser,
  teamMembers,
  getDashboard,
  queryContacts,
  contactFacets,
  exportContacts,
  getContact,
  updateContact,
  bulkUpdateContacts,
  restoreContactFields,
  createContact,
  deleteContacts,
  restoreContacts,
  addActivity,
  uploadDocuments,
  regenerateSummary,
  queryCompanies,
  startImport,
  previewImport,
  runImport,
  getImport,
  undoImport,
  importReportUrl,
  listDeals,
  moveDeal,
  createDeal,
  getFinance,
  getInvoice,
  recordPayment,
  createInvoice,
  setInvoiceStatus,
  duplicateInvoice,
  sendReminder,
  listTasks,
  setTaskDone,
  createTask,
  listNotifications,
  markNotificationsRead,
  search,
  lookupRecords,
} satisfies Backend;

export default sampleBackend;
