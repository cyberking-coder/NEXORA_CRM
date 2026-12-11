/**
 * Live backend (NEXT_PUBLIC_DATA_MODE=live): every screen function calls the Laravel API.
 *
 * Functions are connected module by module (Phase 2: session and users, done; Phase 3: CRM
 * and sales; Phase 4: finance). Until a function is connected it fails with a clear
 * "not connected yet" error, which the screens show with their normal error state. It never
 * returns invented data.
 */
import { ApiError } from "@/lib/api-core";
import type { Backend } from "@/lib/api-contract";
import { sessionTeam, sessionUser } from "@/lib/live/session";

function notConnected(what: string, phase: number) {
  return new ApiError(`${what} isn't connected to the live API yet (planned for phase ${phase}).`, "unavailable", { problem: "client.not_connected" });
}
const pending =
  (what: string, phase: number) =>
  (): Promise<never> =>
    Promise.reject(notConnected(what, phase));
const pendingSync =
  (what: string, phase: number) =>
  (): never => {
    throw notConnected(what, phase);
  };

const liveBackend = {
  currentUser: sessionUser,
  teamMembers: sessionTeam,
  getDashboard: pending("The dashboard", 3),
  listContacts: pending("Contacts", 3),
  getContact: pending("Contact details", 3),
  updateContact: pending("Editing contacts", 3),
  bulkUpdateContacts: pending("Bulk contact updates", 3),
  restoreContactFields: pending("Undoing contact updates", 3),
  createContact: pending("Creating contacts", 3),
  deleteContacts: pending("Deleting contacts", 3),
  restoreContacts: pending("Restoring contacts", 3),
  addActivity: pending("Logging activity", 3),
  uploadDocuments: pending("Document upload", 3),
  regenerateSummary: pending("AI summaries", 9),
  listCompanies: pending("Companies", 3),
  listDeals: pending("The pipeline", 3),
  moveDeal: pending("Moving deals", 3),
  createDeal: pending("Creating deals", 3),
  getFinance: pending("Finance", 4),
  getInvoice: pending("Invoice details", 4),
  recordPayment: pending("Recording payments", 4),
  createInvoice: pending("Creating invoices", 4),
  setInvoiceStatus: pending("Invoice actions", 4),
  duplicateInvoice: pending("Duplicating invoices", 4),
  sendReminder: pending("Payment reminders", 7),
  listTasks: pending("Tasks", 3),
  setTaskDone: pending("Completing tasks", 3),
  createTask: pending("Creating tasks", 3),
  listNotifications: pending("Notifications", 3),
  markNotificationsRead: pending("Notifications", 3),
  search: pending("Search", 3),
  contactOptions: pendingSync("Contact lookups", 3),
  companyOptions: pendingSync("Company lookups", 3),
} satisfies Backend;

export default liveBackend;
