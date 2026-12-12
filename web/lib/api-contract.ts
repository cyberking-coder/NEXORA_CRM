/**
 * The contract between the NEXORA screens and the data layer.
 *
 * Screens import from `@/lib/api`, which forwards to one backend chosen at build time by
 * NEXT_PUBLIC_DATA_MODE: the sample-data backend (used by the demo site and design QA)
 * or the live Laravel API (`live`). Both must implement `Backend` exactly; the type checker
 * enforces it with `satisfies Backend` in each implementation.
 */
import type {
  Activity,
  ActivityType,
  AppNotification,
  Company,
  Contact,
  ContactStatus,
  Deal,
  DealStage,
  DocumentFile,
  ID,
  Invoice,
  InvoiceStatus,
  InvoiceTotals,
  LeadSource,
  LineItem,
  Payment,
  PaymentMethod,
  Pipeline,
  Priority,
  Task,
  TeamMember,
  Ticket,
} from "@/lib/types";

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

export interface ContactRow extends Contact {
  companyName: string | null;
  ownerName: string;
}

export interface DealCard extends Deal {
  companyName: string | null;
  contactName: string;
  ownerName: string;
}

export interface InvoiceRow extends Invoice, InvoiceTotals {
  customerName: string;
  companyName: string | null;
  /** Status shown to users: Partially-paid past due stays "Partially paid", Sent past due becomes "Overdue". */
  displayStatus: InvoiceStatus;
  isOverdue: boolean;
}

export interface PaymentRow extends Payment {
  customerName: string;
  invoiceNumber: string;
}

export interface ActivityItem extends Activity {
  actorName: string;
  contactName: string;
}

export interface TaskItem extends Task {
  contactName: string | null;
  assigneeName: string;
}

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

// ── Server-side lists (D-023) ──────────────────────────────────────────────────────────
// A list screen asks for one page at a time with its sort and filters; the backend filters,
// sorts, pages and counts (capped at 10,000: `capped` means "10,000+").

export interface PageQuery {
  /** Zero-based, as the table counts pages. */
  page: number;
  pageSize: number;
  sort: { id: string; desc: boolean } | null;
}

export interface Page<T> {
  rows: T[];
  total: number;
  capped: boolean;
}

export type ActivityBucket = "today" | "7d" | "30d" | "older" | "none";

export interface ContactQuery extends PageQuery {
  /** Built-in view: all, mine (owned by me), new (created in 7 days), hot (tagged Hot). */
  view: string;
  q: string;
  statuses: ContactStatus[];
  owners: ID[];
  sources: string[];
  activity: ActivityBucket[];
  tags: string[];
  cities: string[];
  companies: ID[];
  /** Created within this many days. */
  createdDays: number | null;
}

/** Filter options and view counts for the Contacts screen. */
export interface ContactFacets {
  team: TeamMember[];
  tags: string[];
  cities: string[];
  companies: { id: ID; name: string }[];
  counts: Record<"all" | "mine" | "new" | "hot", number>;
}

export interface CompanyQuery extends PageQuery {
  q: string;
  /** Show just this company (link from elsewhere). */
  highlight: ID | null;
}

/** Small exports download at once; large ones are built in the background and emailed. */
export type ExportResult = { kind: "download"; rows: ContactRow[] } | { kind: "queued"; count: number };

/** One option in an async record picker (D-024). */
export interface RecordOption {
  id: ID;
  name: string;
  detail: string | null;
}

export interface ImportField {
  key: string;
  label: string;
  required: boolean;
}

export type ImportStatus = "uploaded" | "queued" | "running" | "completed" | "failed" | "undone";

export interface ImportJob {
  id: ID;
  status: ImportStatus;
  columns: string[];
  /** First rows of the file, for mapping. */
  sample: string[][];
  /** Column → field key (or null: don't import). */
  mapping: Record<string, string | null>;
  fields: ImportField[];
  totalRows: number;
  processedRows: number;
  created: number;
  updated: number;
  skipped: number;
  failed: number;
  hasReport: boolean;
  canUndo: boolean;
  error: string | null;
}

export type DuplicatePolicy = "skip" | "update" | "create";

export interface ImportPreview {
  valid: number;
  invalid: number;
  duplicatesInFile: number;
  existing: number;
  /** The first 20 rows as they will be imported. */
  rows: { row: number; values: Record<string, unknown>; error: string | null }[];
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

export type ContactPatch = Partial<Pick<Contact, "name" | "email" | "phone" | "city" | "leadSource" | "ownerId" | "status" | "tags" | "jobTitle" | "companyId">>;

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

export interface PipelineData {
  deals: DealCard[];
  team: TeamMember[];
}

export interface MoveDealExtra {
  value?: number;
  closeDate?: string;
  lostReason?: string;
  lostNote?: string;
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

export interface InvoiceDetail {
  invoice: InvoiceRow;
  payments: PaymentRow[];
  company: Company | null;
  contact: Contact | null;
}

export interface RecordPaymentInput {
  invoiceId: ID;
  amount: number;
  method: PaymentMethod;
  reference: string;
  date: string;
}

export interface NewInvoiceInput {
  contactId: ID;
  issueDate: string;
  dueDate: string;
  items: LineItem[];
  send: boolean;
}

export interface CompanyRow extends Company {
  contacts: number;
  openDeals: number;
  pipelineValue: number;
  outstanding: number;
}

export interface SearchResults {
  contacts: ContactRow[];
  deals: DealCard[];
  invoices: InvoiceRow[];
}

export interface ContactFieldsSnapshot {
  id: ID;
  ownerId: ID;
  status: ContactStatus;
  tags: string[];
}

export interface RemovedContact {
  contact: Contact;
  index: number;
}

export interface NewTaskInput {
  title: string;
  dueAt: string;
  contactId: ID | null;
  assigneeId: ID;
}

export interface Backend {
  // Session
  currentUser(): TeamMember;
  teamMembers(): TeamMember[];
  // Dashboard
  getDashboard(range: DateRange): Promise<DashboardData>;
  // Contacts
  queryContacts(query: ContactQuery): Promise<Page<ContactRow>>;
  contactFacets(): Promise<ContactFacets>;
  exportContacts(query: ContactQuery, ids: ID[] | null): Promise<ExportResult>;
  getContact(id: ID): Promise<ContactDetail>;
  updateContact(id: ID, patch: ContactPatch): Promise<ContactRow>;
  bulkUpdateContacts(ids: ID[], patch: ContactPatch | { addTag: string }): Promise<ContactFieldsSnapshot[]>;
  restoreContactFields(previous: ContactFieldsSnapshot[]): Promise<boolean>;
  createContact(input: NewContactInput): Promise<ContactRow>;
  deleteContacts(ids: ID[]): Promise<RemovedContact[]>;
  restoreContacts(removed: RemovedContact[]): Promise<boolean>;
  addActivity(contactId: ID, type: ActivityType, body: string): Promise<ActivityItem>;
  uploadDocuments(contactId: ID, files: File[]): Promise<DocumentFile[]>;
  regenerateSummary(contactId: ID): Promise<string>;
  // Companies
  queryCompanies(query: CompanyQuery): Promise<Page<CompanyRow>>;
  // Imports (contacts)
  startImport(file: File): Promise<ImportJob>;
  previewImport(id: ID, mapping: Record<string, string | null>, policy: DuplicatePolicy): Promise<ImportPreview>;
  runImport(id: ID): Promise<ImportJob>;
  getImport(id: ID): Promise<ImportJob>;
  undoImport(id: ID): Promise<ImportJob>;
  importReportUrl(id: ID): Promise<string>;
  // Deals
  listDeals(pipeline: Pipeline): Promise<PipelineData>;
  moveDeal(id: ID, stage: DealStage, index: number, extra?: MoveDealExtra): Promise<DealCard>;
  createDeal(input: NewDealInput): Promise<DealCard>;
  // Finance
  getFinance(range: DateRange): Promise<FinanceData>;
  getInvoice(id: ID): Promise<InvoiceDetail>;
  recordPayment(input: RecordPaymentInput): Promise<PaymentRow>;
  createInvoice(input: NewInvoiceInput): Promise<InvoiceRow>;
  setInvoiceStatus(id: ID, status: InvoiceStatus): Promise<{ invoice: InvoiceRow; previous: InvoiceStatus }>;
  duplicateInvoice(id: ID): Promise<InvoiceRow>;
  sendReminder(id: ID, channel: "whatsapp" | "email"): Promise<{ to: string }>;
  // Tasks
  listTasks(): Promise<TaskItem[]>;
  setTaskDone(id: ID, done: boolean): Promise<TaskItem>;
  createTask(input: NewTaskInput): Promise<TaskItem>;
  // Notifications and search
  listNotifications(): Promise<AppNotification[]>;
  markNotificationsRead(ids?: ID[]): Promise<boolean>;
  search(term: string): Promise<SearchResults>;
  // Form lookups (D-024): recent records without a term, matches with one
  // `id` fetches one record, so a form opened for a record can show its name.
  lookupRecords(type: "contact" | "company", term: string, id?: ID): Promise<RecordOption[]>;
}
