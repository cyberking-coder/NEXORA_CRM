import { ApiError } from "@/lib/api";

/** Field errors from a 422 problem, first message per field. */
export function fieldErrors(error: unknown): Record<string, string> {
  if (!(error instanceof ApiError) || !error.details.fields) return {};
  const out: Record<string, string> = {};
  for (const [field, messages] of Object.entries(error.details.fields)) if (messages[0]) out[field] = messages[0];
  return out;
}

/** A sentence for the top of a form when the error isn't about one field. */
export function formError(error: unknown): string | null {
  if (!(error instanceof ApiError)) return "Something went wrong. Please try again.";
  if (error.code === "validation" && error.details.fields && Object.keys(error.details.fields).length > 0) return null;
  if (error.code === "network") return "Can’t reach NEXORA. Check your connection and try again.";
  if (error.code === "rate_limited" && error.details.problem !== "auth.locked") return "Too many attempts. Wait a minute and try again.";
  return error.message;
}

/** Only same-site paths are followed after sign-in. */
export function safeNext(next: string | null | undefined): string {
  return next && next.startsWith("/") && !next.startsWith("//") ? next : "/";
}

export const REDIRECT_ERRORS: Record<string, string> = {
  "integration.awaiting_configuration": "Sign in with Google is awaiting configuration. Use your email and password instead.",
  "auth.no_account": "There’s no NEXORA account for that Google email. Sign up or ask your team for an invitation.",
  "auth.google_failed": "Google sign-in didn’t complete. Please try again.",
};
