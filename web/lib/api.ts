/**
 * The data layer every screen imports. It forwards to one backend chosen at build time:
 *
 *   NEXT_PUBLIC_DATA_MODE=live   the Laravel API (lib/live/api.ts)
 *   NEXT_PUBLIC_DATA_MODE=mock   in-memory sample data (default when unset): demo site, design QA
 *
 * The choice is made by a module alias in next.config.ts, so a live build contains no sample
 * data at all. Signatures are defined once in lib/api-contract.ts.
 */
import backend from "@nexora/backend";

export { ApiError, resolveRange, subscribe, weightedForecast, type ApiErrorCode, type ApiErrorDetails } from "@/lib/api-core";
export type * from "@/lib/api-contract";

export type DataMode = "live" | "mock";
export const DATA_MODE: DataMode = process.env.NEXT_PUBLIC_DATA_MODE === "live" ? "live" : "mock";

export const {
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
} = backend;
