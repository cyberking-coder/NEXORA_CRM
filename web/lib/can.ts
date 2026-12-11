/**
 * Permission checks in the UI (D-038). The API enforces every permission; the UI uses can() only
 * to hide or disable actions the person can't take. The demo build has full access.
 */
import { DATA_MODE } from "@/lib/api";
import { session } from "@/lib/live/session";

export function can(permission: string): boolean {
  if (DATA_MODE !== "live") return true;
  return session()?.permissions.includes(permission) ?? false;
}
