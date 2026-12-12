/**
 * CRM and sales on the live API (Phase 3): maps the API's snake_case records to the view
 * models the screens already use (lib/api-contract.ts). Nothing here invents data: a section
 * the API leaves empty (finance until Phase 4) stays empty or zero.
 */
import { ApiError, emitChange, resolveRange } from "@/lib/api-core";
import type {
  ActivityItem,
  CompanyQuery,
  CompanyRow,
  ContactDetail,
  ContactFacets,
  ContactFieldsSnapshot,
  ContactPatch,
  ContactQuery,
  ContactRow,
  DashboardData,
  DateRange,
  DealCard,
  DuplicatePolicy,
  ExportResult,
  ImportJob,
  ImportPreview,
  ImportStatus,
  MoveDealExtra,
  NewContactInput,
  NewDealInput,
  NewTaskInput,
  Page,
  PipelineData,
  RecordOption,
  RemovedContact,
  SearchResults,
  TaskItem,
} from "@/lib/api-contract";
import { request, type RequestOptions } from "@/lib/live/http";
import { sessionTeam, sessionUser } from "@/lib/live/session";
import {
  DEAL_STAGES,
  type ActivityType,
  type AppNotification,
  type Company,
  type ContactStatus,
  type DealStage,
  type DocumentFile,
  type ID,
  type LeadSource,
  type Pipeline,
  type Priority,
  type TeamMember,
  type Ticket,
} from "@/lib/types";

// ── API shapes (only the fields read here) ─────────────────────────────────────────────

type Ref = { id: string; name: string } | null;

interface ApiContact {
  id: string;
  first_name: string;
  last_name: string | null;
  name: string;
  email: string | null;
  phone: string | null;
  company: Ref;
  job_title: string | null;
  city: string | null;
  source: string;
  status: string;
  owner: Ref;
  tags: string[];
  last_activity_at: string | null;
  ai_summary: string | null;
  created_at: string;
  lock_version: number;
}

interface ApiCompany {
  id: string;
  name: string;
  gstin: string | null;
  industry: string | null;
  size: string | null;
  city: string | null;
  state: string | null;
  stats: { contacts: number; open_deals: number; pipeline_value: string; outstanding: string };
}

interface ApiStage {
  id: string;
  key: string;
  name: string;
  kind: "open" | "won" | "lost";
}

interface ApiDeal {
  id: string;
  name: string;
  value: string;
  pipeline: { id: string; name: string };
  stage: { id: string; key: string; name: string; kind: string };
  contact: Ref;
  company: Ref;
  owner: Ref;
  priority: string;
  close_date: string | null;
  created_at: string;
  won_at: string | null;
  lost_reason: string | null;
  lost_note: string | null;
}

interface ApiActivity {
  id: string;
  type: string;
  title: string;
  body: string | null;
  actor: Ref;
  contact: Ref;
  occurred_at: string;
}

interface ApiTask {
  id: string;
  title: string;
  due_at: string;
  done: boolean;
  assignee: Ref;
  contact: Ref;
}

interface ApiDocument {
  id: string;
  name: string;
  size: number;
  uploaded_by: Ref;
  created_at: string;
}

interface ApiTicket {
  id: string;
  number: string;
  subject: string;
  status: string;
  priority: string;
  contact: Ref;
  updated_at: string;
}

interface ApiFile {
  id: string;
  name: string;
  status: "pending" | "verifying" | "ready" | "rejected";
  reject_reason: string | null;
}

interface ApiImport {
  id: string;
  status: ImportStatus;
  columns: string[];
  sample: string[][];
  mapping: Record<string, string | null> | null;
  total_rows: number | null;
  processed_rows: number | null;
  created: number | null;
  updated: number | null;
  skipped: number | null;
  failed: number | null;
  has_report: boolean;
  can_undo: boolean;
  error: string | null;
  fields?: Record<string, { label: string; required: boolean }>;
}

interface ListMeta {
  total: number;
  total_capped: boolean;
}

const get = <T>(path: string, query?: RequestOptions["query"]) => request<{ data: T }>("GET", path, { query }).then((r) => r.data);
const send = <T>(method: "POST" | "PATCH" | "PUT" | "DELETE", path: string, body?: unknown) =>
  request<{ data: T }>(method, path, { body, idempotencyKey: newKey() }).then((r) => r?.data as T);

function newKey() {
  return typeof crypto !== "undefined" && "randomUUID" in crypto ? crypto.randomUUID() : `${Date.now()}-${Math.random()}`;
}

const num = (v: string | number | null | undefined) => (v === null || v === undefined ? 0 : Number(v));

/** A date picked in the browser is IST midnight as ISO; the API wants that IST day as Y-m-d. */
export function toIstDay(iso: string) {
  if (/^\d{4}-\d{2}-\d{2}$/.test(iso)) return iso;
  return new Date(Date.parse(iso) + 330 * 60_000).toISOString().slice(0, 10);
}

// The API refuses an edit made on an old copy (409, D-012): remember the version each
// record was read at and send it back with the change.
const versions = new Map<ID, number>();

// ── Mapping ─────────────────────────────────────────────────────────────────────────────

function toContactRow(c: ApiContact): ContactRow {
  versions.set(c.id, c.lock_version);
  return {
    id: c.id,
    name: c.name,
    email: c.email ?? "",
    phone: c.phone ?? "",
    companyId: c.company?.id ?? null,
    jobTitle: c.job_title,
    city: c.city,
    leadSource: c.source as LeadSource,
    ownerId: c.owner?.id ?? "",
    followerIds: [],
    status: c.status as ContactStatus,
    tags: c.tags,
    createdAt: c.created_at,
    lastActivityAt: c.last_activity_at,
    aiSummary: c.ai_summary,
    companyName: c.company?.name ?? null,
    ownerName: c.owner?.name ?? "Unassigned",
  };
}

function toCompany(c: ApiCompany): Company {
  return { id: c.id, name: c.name, industry: c.industry ?? "", size: c.size ?? "", city: c.city ?? "", state: c.state ?? "", gstin: c.gstin ?? "" };
}

function toCompanyRow(c: ApiCompany): CompanyRow {
  return { ...toCompany(c), contacts: c.stats.contacts, openDeals: c.stats.open_deals, pipelineValue: num(c.stats.pipeline_value), outstanding: num(c.stats.outstanding) };
}

const isStage = (key: string): key is DealStage => (DEAL_STAGES as readonly string[]).includes(key);

function toDealCard(d: ApiDeal, order = 0): DealCard {
  return {
    id: d.id,
    name: d.name,
    pipeline: d.pipeline.name as Pipeline,
    companyId: d.company?.id ?? null,
    contactId: d.contact?.id ?? "",
    value: num(d.value),
    stage: (isStage(d.stage.key) ? d.stage.key : d.stage.kind === "won" ? "won" : d.stage.kind === "lost" ? "lost" : "new") as DealStage,
    priority: d.priority as Priority,
    closeDate: d.close_date ?? "",
    ownerId: d.owner?.id ?? "",
    order,
    createdAt: d.created_at,
    wonAt: d.won_at,
    lostReason: d.lost_reason,
    lostNote: d.lost_note,
    companyName: d.company?.name ?? null,
    contactName: d.contact?.name ?? "",
    ownerName: d.owner?.name ?? "Unassigned",
  };
}

// The timeline knows eight kinds; the API's record events (changes, tasks, tickets, system
// notes) show as stage changes or notes.
const TIMELINE_TYPES: ActivityType[] = ["call", "email", "whatsapp", "sms", "note", "meeting", "payment", "stage"];
function toActivityItem(a: ApiActivity): ActivityItem {
  const type = (TIMELINE_TYPES as string[]).includes(a.type) ? (a.type as ActivityType) : a.type === "change" ? "stage" : "note";
  return {
    id: a.id,
    contactId: a.contact?.id ?? "",
    type,
    title: a.title,
    body: a.body,
    actorId: a.actor?.id ?? "",
    at: a.occurred_at,
    actorName: a.actor?.name ?? "NEXORA",
    contactName: a.contact?.name ?? "",
  };
}

function toTaskItem(t: ApiTask): TaskItem {
  return {
    id: t.id,
    title: t.title,
    dueAt: t.due_at,
    contactId: t.contact?.id ?? null,
    assigneeId: t.assignee?.id ?? "",
    done: t.done,
    contactName: t.contact?.name ?? null,
    assigneeName: t.assignee?.name ?? "Unassigned",
  };
}

function toDocument(d: ApiDocument, contactId: ID): DocumentFile & { uploadedByName: string } {
  return { id: d.id, contactId, name: d.name, size: d.size, uploadedById: d.uploaded_by?.id ?? "", at: d.created_at, uploadedByName: d.uploaded_by?.name ?? "" };
}

function toTicket(t: ApiTicket, contactId: ID): Ticket {
  const status = t.status === "Open" || t.status === "Pending" ? t.status : "Resolved";
  return { id: t.id, number: t.number, contactId: t.contact?.id ?? contactId, subject: t.subject, priority: t.priority as Priority, status, updatedAt: t.updated_at };
}

const memberFor = (ref: Ref): TeamMember | null => {
  if (!ref) return null;
  return sessionTeam().find((m) => m.id === ref.id) ?? { id: ref.id, name: ref.name, email: "", role: "Read-only", target: 0 };
};

// ── Dashboard ───────────────────────────────────────────────────────────────────────────

interface ApiDashboard {
  revenue: { value: string; previous: string; spark: number[] };
  outstanding: { value: string; previous: string; overdue: string; spark: number[] };
  monthly: { month: string; revenue: string; expenses: string; profit: string }[];
  pipeline: { value: string; previous: string; active_deals: number } | null;
  conversion: { value: number; previous: number } | null;
  stages: { key: string; count: number; value: string }[];
  funnel: { label: string; count: number }[];
  top_source: { source: string; won: number } | null;
  recent_activity: ApiActivity[];
  upcoming_tasks: ApiTask[];
  team: { member: { id: string; name: string }; target: string; won: string }[];
}

export async function getDashboard(range: DateRange): Promise<DashboardData> {
  const r = resolveRange(range);
  const iso = (ms: number) => new Date(ms).toISOString();
  const d = await get<ApiDashboard>("/dashboard", { start: iso(r.start), end: iso(r.end), prev_start: iso(r.prevStart), prev_end: iso(r.prevEnd) });
  return {
    rangeLabel: r.label,
    revenue: { value: num(d.revenue.value), previous: num(d.revenue.previous), spark: d.revenue.spark },
    // A section the role may not see arrives empty (D-085) and shows as zero.
    pipeline: { value: num(d.pipeline?.value), previous: num(d.pipeline?.previous), activeDeals: d.pipeline?.active_deals ?? 0, spark: [] },
    conversion: { value: d.conversion?.value ?? 0, previous: d.conversion?.previous ?? 0, spark: [] },
    outstanding: { value: num(d.outstanding.value), previous: num(d.outstanding.previous), overdue: num(d.outstanding.overdue), spark: d.outstanding.spark },
    monthly: d.monthly.map((m) => ({ month: m.month, revenue: num(m.revenue), expenses: num(m.expenses), profit: num(m.profit) })),
    stages: d.stages.filter((s) => isStage(s.key)).map((s) => ({ stage: s.key as DealStage, count: s.count, value: num(s.value) })),
    funnel: d.funnel,
    topSource: d.top_source ? { source: d.top_source.source as LeadSource, won: d.top_source.won } : null,
    outstandingInvoices: [],
    recentActivity: d.recent_activity.map(toActivityItem),
    upcomingTasks: d.upcoming_tasks.map(toTaskItem),
    team: d.team.map((t) => ({ member: { ...(memberFor(t.member) as TeamMember), target: num(t.target) }, won: num(t.won) })),
  };
}

// ── Contacts ────────────────────────────────────────────────────────────────────────────

const CONTACT_SORTS: Record<string, string> = {
  name: "name",
  company: "company",
  leadSource: "source",
  owner: "owner",
  status: "status",
  lastActivity: "last_activity_at",
  created: "created_at",
};

function daysAgo(days: number) {
  return toIstDay(new Date(Date.now() - days * 86_400_000).toISOString());
}

/** The list filters as API query parameters (also sent with "export everything shown"). */
function contactFilters(q: ContactQuery): Record<string, string> {
  const filter: Record<string, string> = {};
  const owners = q.view === "mine" ? ["me"] : q.owners;
  const tags = q.view === "hot" ? ["Hot"] : q.tags;
  const createdDays = Math.min(q.view === "new" ? 7 : Infinity, q.createdDays ?? Infinity);
  if (q.statuses.length) filter.status = q.statuses.join(",");
  if (owners.length) filter.owner = owners.join(",");
  if (q.sources.length) filter.source = q.sources.join(",");
  if (q.activity.length) filter.activity = q.activity.join(",");
  if (tags.length) filter.tag = tags.join(",");
  if (q.cities.length) filter.city = q.cities.join(",");
  if (q.companies.length) filter.company = q.companies.join(",");
  if (Number.isFinite(createdDays)) filter.created_from = daysAgo(createdDays);
  return filter;
}

function pageParams(q: { page: number; pageSize: number; sort: { id: string; desc: boolean } | null }, sorts: Record<string, string>) {
  const key = q.sort ? sorts[q.sort.id] : undefined;
  return { page: q.page + 1, per_page: q.pageSize, sort: key ? `${q.sort?.desc ? "-" : ""}${key}` : undefined };
}

const prefixed = (filter: Record<string, string>) => Object.fromEntries(Object.entries(filter).map(([k, v]) => [`filter[${k}]`, v]));

export async function queryContacts(q: ContactQuery): Promise<Page<ContactRow>> {
  const res = await request<{ data: ApiContact[]; meta: ListMeta }>("GET", "/contacts", { query: { ...pageParams(q, CONTACT_SORTS), q: q.q.trim() || undefined, ...prefixed(contactFilters(q)) } });
  return { rows: res.data.map(toContactRow), total: res.meta.total, capped: res.meta.total_capped };
}

export async function contactFacets(): Promise<ContactFacets> {
  const f = await get<Omit<ContactFacets, "team">>("/contacts/facets");
  return { ...f, team: sessionTeam() };
}

export async function exportContacts(q: ContactQuery, ids: ID[] | null): Promise<ExportResult> {
  const e = await send<{ rows: number }>("POST", "/exports", { entity: "contact", format: "csv", ...(ids ? { ids } : { q: q.q.trim() || undefined, filter: contactFilters(q) }) });
  return { kind: "queued", count: e.rows };
}

interface ApiContactDetail extends ApiContact {
  deals: ApiDeal[];
  activities: ApiActivity[];
  documents: ApiDocument[];
  tickets: ApiTicket[];
  followers: { id: string; name: string }[];
}

export async function getContact(id: ID): Promise<ContactDetail> {
  const c = await get<ApiContactDetail>(`/contacts/${id}`);
  const company = c.company ? await get<ApiCompany>(`/companies/${c.company.id}`).then(toCompany).catch(() => null) : null;
  const followers = c.followers.map((f) => memberFor(f) as TeamMember);
  return {
    contact: { ...toContactRow(c), followerIds: followers.map((f) => f.id) },
    company,
    deals: c.deals.map((d) => toDealCard(d)),
    activities: c.activities.map(toActivityItem),
    documents: c.documents.map((d) => toDocument(d, c.id)),
    invoices: [],
    tickets: c.tickets.map((t) => toTicket(t, c.id)),
    owner: memberFor(c.owner),
    followers,
    team: sessionTeam(),
  };
}

function contactBody(patch: ContactPatch): Record<string, unknown> {
  const body: Record<string, unknown> = {};
  if (patch.name !== undefined) {
    const [first, ...rest] = patch.name.trim().split(/\s+/);
    body.first_name = first;
    body.last_name = rest.join(" ") || null;
  }
  if (patch.email !== undefined) body.email = patch.email || null;
  if (patch.phone !== undefined) body.phone = patch.phone || null;
  if (patch.city !== undefined) body.city = patch.city || null;
  if (patch.jobTitle !== undefined) body.job_title = patch.jobTitle || null;
  if (patch.leadSource !== undefined) body.source = patch.leadSource;
  if (patch.status !== undefined) body.status = patch.status;
  if (patch.ownerId !== undefined) body.owner_id = patch.ownerId;
  if (patch.companyId !== undefined) body.company_id = patch.companyId;
  if (patch.tags !== undefined) body.tags = patch.tags;
  return body;
}

export async function updateContact(id: ID, patch: ContactPatch): Promise<ContactRow> {
  let version = versions.get(id);
  if (version === undefined) version = (await get<ApiContact>(`/contacts/${id}`)).lock_version;
  return toContactRow(await send<ApiContact>("PATCH", `/contacts/${id}`, { ...contactBody(patch), lock_version: version }));
}

export async function createContact(input: NewContactInput): Promise<ContactRow> {
  const c = await send<ApiContact>("POST", "/contacts", {
    first_name: input.firstName.trim(),
    last_name: input.lastName.trim() || null,
    email: input.email.trim() || null,
    phone: input.phone.trim() || null,
    company_id: input.companyId,
    job_title: input.jobTitle.trim() || null,
    city: input.city.trim() || null,
    source: input.leadSource,
    owner_id: input.ownerId,
    status: input.status,
  });
  return toContactRow(c);
}

// Bulk changes run on the server and are undone by operation id (D-030). The screens hold
// on to the snapshot list a change returns and give it back to undo it.
const operations = new WeakMap<object, ID>();

interface ApiOperation {
  id: string;
  status: string;
  total: number;
}

export async function bulkUpdateContacts(ids: ID[], patch: ContactPatch | { addTag: string }): Promise<ContactFieldsSnapshot[]> {
  const body =
    "addTag" in patch
      ? { entity: "contact", action: "add_tag", ids, tag: patch.addTag }
      : { entity: "contact", action: "update", ids, changes: Object.fromEntries(Object.entries(contactBody(patch)).filter(([k]) => ["owner_id", "status", "source"].includes(k))) };
  const op = await send<ApiOperation>("POST", "/bulk", body);
  const snapshots: ContactFieldsSnapshot[] = ids.map((id) => ({ id, ownerId: "", status: "New", tags: [] }));
  operations.set(snapshots, op.id);
  return snapshots;
}

export async function restoreContactFields(previous: ContactFieldsSnapshot[]): Promise<boolean> {
  const id = operations.get(previous);
  if (!id) throw new ApiError("This change can no longer be undone.", "conflict");
  await send("POST", `/bulk/${id}/undo`);
  return true;
}

export async function deleteContacts(ids: ID[]): Promise<RemovedContact[]> {
  const res = await send<{ deleted: string[] }>("POST", "/contacts/delete", { ids });
  // Undo restores by id; the rest of the record stays on the server.
  return res.deleted.map((id, index) => ({ index, contact: { id } as RemovedContact["contact"] }));
}

export async function restoreContacts(removed: RemovedContact[]): Promise<boolean> {
  await send("POST", "/contacts/restore", { ids: removed.map((r) => r.contact.id) });
  return true;
}

export async function addActivity(contactId: ID, type: ActivityType, body: string): Promise<ActivityItem> {
  return toActivityItem(await send<ApiActivity>("POST", "/activities", { subject: "contact", id: contactId, type, body }));
}

// ── Files ───────────────────────────────────────────────────────────────────────────────

/**
 * Upload straight to storage (D-027): ask for a signed URL, PUT the bytes there, then tell
 * the API, which checks the size and scans the file in the background.
 */
async function uploadFile(file: File, purpose: "document" | "import"): Promise<ApiFile> {
  const mime = file.type || (file.name.toLowerCase().endsWith(".csv") ? "text/csv" : "application/octet-stream");
  const { file: record, upload } = await send<{ file: ApiFile; upload: { url: string; method: "PUT"; headers: Record<string, string> } }>("POST", "/files", { name: file.name, size: file.size, mime, purpose });
  let res: Response;
  try {
    res = await fetch(upload.url, { method: upload.method, headers: upload.headers, body: file });
  } catch {
    throw new ApiError(`Couldn’t upload ${file.name}. Check your connection and try again.`, "network");
  }
  if (!res.ok) throw new ApiError(`Couldn’t upload ${file.name} (storage answered ${res.status}).`, "server", { status: res.status });
  const confirmed = await send<ApiFile>("POST", `/files/${record.id}/confirm`);
  if (confirmed.status === "rejected") throw new ApiError(`${file.name} was refused: ${confirmed.reject_reason ?? "it failed the safety check"}.`, "validation");
  return confirmed;
}

export async function uploadDocuments(contactId: ID, files: File[]): Promise<DocumentFile[]> {
  const uploaded: ApiFile[] = [];
  for (const f of files) uploaded.push(await uploadFile(f, "document"));
  const docs = await send<ApiDocument[]>("POST", "/documents", { subject: "contact", id: contactId, file_ids: uploaded.map((f) => f.id) });
  return docs.map((d) => toDocument(d, contactId));
}

// ── Companies ───────────────────────────────────────────────────────────────────────────

const COMPANY_SORTS: Record<string, string> = { name: "name", industry: "industry", city: "city", contacts: "contacts", deals: "open_deals", pipeline: "pipeline_value" };

export async function queryCompanies(q: CompanyQuery): Promise<Page<CompanyRow>> {
  const res = await request<{ data: ApiCompany[]; meta: ListMeta }>("GET", "/companies", {
    query: { ...pageParams(q, COMPANY_SORTS), q: q.q.trim() || undefined, "filter[id]": q.highlight ?? undefined },
  });
  return { rows: res.data.map(toCompanyRow), total: res.meta.total, capped: res.meta.total_capped };
}

// ── Imports ─────────────────────────────────────────────────────────────────────────────

function toImportJob(i: ApiImport, fields?: ImportJob["fields"]): ImportJob {
  return {
    id: i.id,
    status: i.status,
    columns: i.columns,
    sample: i.sample,
    mapping: i.mapping ?? {},
    fields: fields ?? Object.entries(i.fields ?? {}).map(([key, f]) => ({ key, label: f.label, required: f.required })),
    totalRows: i.total_rows ?? 0,
    processedRows: i.processed_rows ?? 0,
    created: i.created ?? 0,
    updated: i.updated ?? 0,
    skipped: i.skipped ?? 0,
    failed: i.failed ?? 0,
    hasReport: i.has_report,
    canUndo: i.can_undo,
    error: i.error,
  };
}

const sleep = (ms: number) => new Promise((r) => setTimeout(r, ms));

export async function startImport(file: File): Promise<ImportJob> {
  let uploaded = await uploadFile(file, "import");
  // The safety check runs in the background; wait for it (90 s at most), asking less often as time passes.
  for (let i = 0, waited = 0; uploaded.status === "verifying" && waited < 90_000; i++) {
    const delay = Math.min(1000 * (i + 1), 5000); // 1, 2, 3, 4, 5, 5… s
    await sleep(delay);
    waited += delay;
    uploaded = await get<ApiFile>(`/files/${uploaded.id}`);
  }
  if (uploaded.status === "rejected") throw new ApiError(`This file was refused: ${uploaded.reject_reason ?? "it failed the safety check"}.`, "validation");
  if (uploaded.status !== "ready") throw new ApiError("The file is still being checked. Try again in a minute.", "unavailable");
  return toImportJob(await send<ApiImport>("POST", "/imports", { entity: "contact", file_id: uploaded.id }));
}

export async function previewImport(id: ID, mapping: Record<string, string | null>, policy: DuplicatePolicy): Promise<ImportPreview> {
  const res = await send<ApiImport & { preview: { valid: number; invalid: number; duplicates_in_file: number; existing: number; rows: ImportPreview["rows"] } }>("POST", `/imports/${id}/preview`, {
    mapping,
    duplicate_policy: policy,
  });
  const p = res.preview;
  return { valid: p.valid, invalid: p.invalid, duplicatesInFile: p.duplicates_in_file, existing: p.existing, rows: p.rows };
}

export async function runImport(id: ID): Promise<ImportJob> {
  return toImportJob(await send<ApiImport>("POST", `/imports/${id}/start`));
}

// An import runs in the background: when it ends, open lists refresh once.
const finishedImports = new Set<ID>();

export async function getImport(id: ID): Promise<ImportJob> {
  const job = toImportJob(await get<ApiImport>(`/imports/${id}`));
  if ((job.status === "completed" || job.status === "failed") && !finishedImports.has(id)) {
    finishedImports.add(id);
    emitChange();
  }
  return job;
}

export async function undoImport(id: ID): Promise<ImportJob> {
  return toImportJob(await send<ApiImport>("POST", `/imports/${id}/undo`));
}

export async function importReportUrl(id: ID): Promise<string> {
  return (await get<{ url: string }>(`/imports/${id}/report`)).url;
}

// ── Deals ───────────────────────────────────────────────────────────────────────────────

interface ApiBoard {
  pipeline: { id: string; name: string; stages: ApiStage[] };
  stages: (ApiStage & { deals: ApiDeal[] })[];
}

// The board as last read: stage ids per pipeline and the card order in each column, so a
// drop at position n can be sent as "after card X, before card Y".
const boards = new Map<Pipeline, { stages: Map<DealStage, string>; columns: Map<DealStage, ID[]> }>();
const dealPipeline = new Map<ID, Pipeline>();

export async function listDeals(pipeline: Pipeline): Promise<PipelineData> {
  const board = await get<ApiBoard>("/deals/board", { pipeline });
  const stages = new Map<DealStage, string>();
  const columns = new Map<DealStage, ID[]>();
  const deals: DealCard[] = [];
  for (const s of board.stages) {
    if (!isStage(s.key)) continue; // The board shows the six standard stages (D-097).
    stages.set(s.key, s.id);
    columns.set(s.key, s.deals.map((d) => d.id));
    s.deals.forEach((d, i) => {
      dealPipeline.set(d.id, pipeline);
      deals.push(toDealCard(d, i));
    });
  }
  boards.set(pipeline, { stages, columns });
  return { deals, team: sessionTeam() };
}

async function boardFor(pipeline: Pipeline) {
  if (!boards.has(pipeline)) await listDeals(pipeline);
  return boards.get(pipeline)!;
}

export async function moveDeal(id: ID, stage: DealStage, index: number, extra: MoveDealExtra = {}): Promise<DealCard> {
  const pipeline = dealPipeline.get(id) ?? "Sales";
  const board = await boardFor(pipeline);
  const stageId = board.stages.get(stage);
  if (!stageId) throw new ApiError("This stage isn’t on the board any more. Reload the pipeline.", "conflict");
  const column = (board.columns.get(stage) ?? []).filter((d) => d !== id);
  const at = Math.max(0, Math.min(index, column.length));
  const moved = await send<ApiDeal>("POST", `/deals/${id}/move`, {
    stage_id: stageId,
    after_id: column[at - 1] ?? null,
    before_id: column[at] ?? null,
    value: extra.value,
    close_date: extra.closeDate ? toIstDay(extra.closeDate) : undefined,
    lost_reason: extra.lostReason,
    lost_note: extra.lostNote,
  });
  for (const [key, ids] of board.columns) board.columns.set(key, ids.filter((d) => d !== id));
  column.splice(at, 0, id);
  board.columns.set(stage, column);
  return toDealCard(moved, at);
}

export async function createDeal(input: NewDealInput): Promise<DealCard> {
  const board = await boardFor(input.pipeline);
  const deal = await send<ApiDeal>("POST", "/deals", {
    name: input.name.trim(),
    value: input.value,
    stage_id: board.stages.get(input.stage),
    contact_id: input.contactId,
    priority: input.priority,
    close_date: input.closeDate ? toIstDay(input.closeDate) : null,
    owner_id: input.ownerId,
  });
  dealPipeline.set(deal.id, input.pipeline);
  return toDealCard(deal);
}

// ── Tasks ───────────────────────────────────────────────────────────────────────────────

/** Open tasks (soonest first, up to 100) then the 25 most recently due done ones (D-098). */
// Completed tasks change only when someone ticks or unticks one, so the second request is
// reused for a minute unless this browser changed a task (D-102). Open tasks are always fresh.
const DONE_TASKS_TTL_MS = 60_000;
let doneTasks: { at: number; items: ApiTask[] } | null = null;

export async function listTasks(): Promise<TaskItem[]> {
  const fresh = doneTasks !== null && Date.now() - doneTasks.at < DONE_TASKS_TTL_MS;
  const [open, done] = await Promise.all([
    request<{ data: ApiTask[] }>("GET", "/tasks", { query: { "filter[when]": "open", sort: "due_at", per_page: 100 } }),
    fresh && doneTasks ? Promise.resolve({ data: doneTasks.items }) : request<{ data: ApiTask[] }>("GET", "/tasks", { query: { "filter[when]": "done", sort: "-due_at", per_page: 25 } }),
  ]);
  if (!fresh) doneTasks = { at: Date.now(), items: done.data };
  return [...open.data, ...done.data].map(toTaskItem);
}

export async function setTaskDone(id: ID, done: boolean): Promise<TaskItem> {
  doneTasks = null;
  const task = await send<ApiTask>("PATCH", `/tasks/${id}`, { done });
  doneTasks = null; // a list read during the write may have cached the old state
  return toTaskItem(task);
}

export async function createTask(input: NewTaskInput): Promise<TaskItem> {
  return toTaskItem(await send<ApiTask>("POST", "/tasks", { title: input.title.trim(), due_at: input.dueAt, contact_id: input.contactId, assignee_id: input.assigneeId }));
}

// ── Notifications, search, lookups ──────────────────────────────────────────────────────

interface ApiNotification {
  id: string;
  kind: string;
  text: string;
  href: string;
  read: boolean;
  created_at: string;
}

const NOTIFICATION_KINDS: Record<string, AppNotification["kind"]> = { payment: "payment", deal: "deal", lead: "deal", task: "task", ticket: "task", mention: "mention", invoice: "invoice" };

export async function listNotifications(): Promise<AppNotification[]> {
  const items = await get<ApiNotification[]>("/notifications");
  return items.map((n) => ({ id: n.id, kind: NOTIFICATION_KINDS[n.kind] ?? "task", text: n.text, href: n.href, read: n.read, at: n.created_at }));
}

export async function markNotificationsRead(ids?: ID[]): Promise<boolean> {
  await send("POST", "/notifications/read", ids ? { ids } : {});
  return true;
}

interface ApiMatch {
  id: string;
  name: string;
  detail: string | null;
  status: string | null;
  value?: string;
}

export async function search(term: string): Promise<SearchResults> {
  const q = term.trim();
  if (q.length < 2) return { contacts: [], deals: [], invoices: [] };
  const r = await get<{ contacts: ApiMatch[]; deals: ApiMatch[] }>("/search", { q });
  const me = sessionUser();
  return {
    contacts: r.contacts.map((c) => ({
      id: c.id,
      name: c.name,
      email: "",
      phone: "",
      companyId: null,
      jobTitle: null,
      city: null,
      leadSource: "Website",
      ownerId: me.id,
      followerIds: [],
      status: (c.status ?? "New") as ContactStatus,
      tags: [],
      createdAt: "",
      lastActivityAt: null,
      aiSummary: null,
      companyName: c.detail,
      ownerName: "",
    })),
    deals: r.deals.map((d) => ({
      id: d.id,
      name: d.name,
      pipeline: "Sales",
      companyId: null,
      contactId: "",
      value: num(d.value),
      stage: "new",
      priority: "Medium",
      closeDate: "",
      ownerId: "",
      order: 0,
      createdAt: "",
      wonAt: null,
      lostReason: null,
      lostNote: null,
      companyName: d.detail,
      contactName: "",
      ownerName: "",
    })),
    // Invoices arrive with Finance (Phase 4).
    invoices: [],
  };
}

export async function lookupRecords(type: "contact" | "company", term: string, id?: ID): Promise<RecordOption[]> {
  const rows = await get<ApiMatch[]>(`/lookups/${type}`, { q: term.trim() || undefined, id });
  return rows.map((r) => ({ id: r.id, name: r.name, detail: r.detail }));
}
