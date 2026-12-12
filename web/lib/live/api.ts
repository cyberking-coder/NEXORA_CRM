/**
 * Live backend (NEXT_PUBLIC_DATA_MODE=live): every screen function calls the Laravel API.
 *
 * Functions are connected module by module (Phase 2: session and users; Phase 3: CRM and
 * sales; Phase 4: finance). Until a function is connected it fails with a clear
 * "not connected yet" error, which the screens show with their normal error state. It never
 * returns invented data.
 */
import { ApiError } from "@/lib/api-core";
import type { Backend } from "@/lib/api-contract";
import * as crm from "@/lib/live/crm";
import { sessionTeam, sessionUser } from "@/lib/live/session";

function notConnected(what: string, phase: number) {
  return new ApiError(`${what} isn't connected to the live API yet (planned for phase ${phase}).`, "unavailable", { problem: "client.not_connected" });
}
const pending =
  (what: string, phase: number) =>
  (): Promise<never> =>
    Promise.reject(notConnected(what, phase));

const liveBackend = {
  currentUser: sessionUser,
  teamMembers: sessionTeam,
  getDashboard: crm.getDashboard,
  queryContacts: crm.queryContacts,
  contactFacets: crm.contactFacets,
  exportContacts: crm.exportContacts,
  getContact: crm.getContact,
  updateContact: crm.updateContact,
  bulkUpdateContacts: crm.bulkUpdateContacts,
  restoreContactFields: crm.restoreContactFields,
  createContact: crm.createContact,
  deleteContacts: crm.deleteContacts,
  restoreContacts: crm.restoreContacts,
  addActivity: crm.addActivity,
  uploadDocuments: crm.uploadDocuments,
  regenerateSummary: pending("AI summaries", 9),
  queryCompanies: crm.queryCompanies,
  startImport: crm.startImport,
  previewImport: crm.previewImport,
  runImport: crm.runImport,
  getImport: crm.getImport,
  undoImport: crm.undoImport,
  importReportUrl: crm.importReportUrl,
  listDeals: crm.listDeals,
  moveDeal: crm.moveDeal,
  createDeal: crm.createDeal,
  getFinance: pending("Finance", 4),
  getInvoice: pending("Invoice details", 4),
  recordPayment: pending("Recording payments", 4),
  createInvoice: pending("Creating invoices", 4),
  setInvoiceStatus: pending("Invoice actions", 4),
  duplicateInvoice: pending("Duplicating invoices", 4),
  sendReminder: pending("Payment reminders", 7),
  listTasks: crm.listTasks,
  setTaskDone: crm.setTaskDone,
  createTask: crm.createTask,
  listNotifications: crm.listNotifications,
  markNotificationsRead: crm.markNotificationsRead,
  search: crm.search,
  lookupRecords: crm.lookupRecords,
} satisfies Backend;

export default liveBackend;
