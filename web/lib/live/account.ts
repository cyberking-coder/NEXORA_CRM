/**
 * Live API calls for sign-in, the signed-in account and business administration (Phase 2).
 * Screens call these only in live mode; the demo build shows a notice instead.
 */
import { request } from "@/lib/live/http";

// ── Shapes returned by the API ──────────────────────────────────────────────────────────

export interface MeTenant {
  id: string;
  name: string;
  legal_name: string | null;
  gstin: string | null;
  state_code: string | null;
  billing_address: { line1?: string | null; line2?: string | null; city?: string | null; state?: string | null; pincode?: string | null } | null;
  status: "trial" | "active" | "suspended" | "cancelled";
  trial_ends_at: string | null;
  timezone: string;
  fy_start_month: number;
  currency: string;
  plan: { code: string; name: string };
  lock_version: number;
}

export interface Me {
  user: { id: string; name: string; email: string; phone: string | null; email_verified: boolean; two_factor_enabled: boolean; has_password: boolean; created_at: string };
  tenant: MeTenant | null;
  membership: { id: string; role: string | null; visibility: "own" | "team" | "all"; team: { id: string; name: string } | null; lock_version: number } | null;
  permissions: string[];
  two_factor_required: boolean;
  tenants: { id: string; name: string; role: string | null; status: string; current: boolean }[];
}

export type SignInResult = { status: "authenticated"; me: Me } | { status: "two_factor_required" };

export interface Member {
  id: string;
  membership_id: string;
  name: string;
  email: string;
  phone: string | null;
  role: string | null;
  team: { id: string; name: string } | null;
  status: "active" | "suspended";
  two_factor_enabled: boolean;
  joined_at: string | null;
  last_login_at: string | null;
  lock_version: number;
}

export interface Invitation {
  id: string;
  email: string;
  role: string;
  team: { id: string; name: string } | null;
  status: "pending" | "accepted" | "revoked" | "expired";
  invited_by: string;
  expires_at: string;
  created_at: string;
}

export interface RoleInfo {
  name: string;
  description: string;
  visibility: "own" | "team" | "all";
  two_factor_required: boolean;
  permissions: string[];
  members: number;
}

export interface Team {
  id: string;
  name: string;
  members: number;
  lock_version: number;
}

export interface ApiToken {
  id: number;
  name: string;
  abilities: string[];
  last_used_at: string | null;
  expires_at: string | null;
  created_at: string | null;
}

export interface SessionInfo {
  id: string;
  ip_address: string | null;
  user_agent: string | null;
  signed_in_at: string;
  last_active_at: string;
  current: boolean;
}

export interface Usage {
  plan: { code: string; name: string };
  status: string;
  trial_ends_at: string | null;
  usage: Record<string, { used: number; limit: number | null }>;
}

// ── Sign-in (public) ─────────────────────────────────────────────────────────────────────

export const authProviders = () =>
  request<{ registration: boolean; google: { status: "connected" | "awaiting_configuration"; label: string } }>("GET", "/auth/providers");
export const login = (email: string, password: string) => request<SignInResult>("POST", "/auth/login", { body: { email, password } });
export const twoFactorChallenge = (input: { code: string } | { recovery_code: string }) => request<SignInResult>("POST", "/auth/two-factor-challenge", { body: input });
export const sendLoginCode = (email: string) => request<{ status: "sent" }>("POST", "/auth/login-code", { body: { email } });
export const verifyLoginCode = (email: string, code: string) => request<SignInResult>("POST", "/auth/login-code/verify", { body: { email, code } });
export const register = (input: { name: string; company_name: string; email: string; phone?: string; password: string; password_confirmation: string }) =>
  request<SignInResult>("POST", "/auth/register", { body: input });
export const forgotPassword = (email: string) => request<{ status: "sent" }>("POST", "/auth/forgot-password", { body: { email } });
export const resetPassword = (input: { token: string; email: string; password: string; password_confirmation: string }) =>
  request<{ status: "reset" }>("POST", "/auth/reset-password", { body: input });
export const logout = () => request<void>("POST", "/auth/logout");
export const previewInvitation = (token: string) =>
  request<{ business: string; email: string; role: string; invited_by: string; expires_at: string; account_exists: boolean }>("GET", "/invitations/preview", { query: { token } });
export const acceptInvitation = (input: { token: string; name?: string; password?: string; password_confirmation?: string }) =>
  request<{ status: "accepted"; tenant: string }>("POST", "/invitations/accept", { body: input });

// ── The signed-in account ────────────────────────────────────────────────────────────────

export const getMe = (signal?: AbortSignal) => request<Me>("GET", "/me", { signal });
export const updateProfile = (input: { name?: string; phone?: string | null }) => request<Me>("PATCH", "/me", { body: input });
export const changePassword = (input: { current_password?: string; password: string; password_confirmation: string }) =>
  request<{ status: "changed"; sessions_ended: number; tokens_revoked: number }>("PUT", "/me/password", { body: input });
export const switchTenant = (tenant: string) => request<Me>("POST", "/me/switch-tenant", { body: { tenant } });
export const sendEmailVerification = () => request<{ status: string }>("POST", "/me/email/verification-code");
export const verifyEmail = (code: string) => request<Me>("POST", "/me/email/verify", { body: { code } });
export const startTwoFactor = (password?: string) => request<{ secret: string; otpauth_url: string; qr_svg: string }>("POST", "/me/two-factor", { body: { password } });
export const confirmTwoFactor = (code: string) => request<{ recovery_codes: string[] }>("POST", "/me/two-factor/confirm", { body: { code } });
export const newRecoveryCodes = (password?: string) => request<{ recovery_codes: string[] }>("POST", "/me/two-factor/recovery-codes", { body: { password } });
export const disableTwoFactor = (password?: string) => request<void>("DELETE", "/me/two-factor", { body: { password } });
export const listSessions = () => request<{ data: SessionInfo[] }>("GET", "/me/sessions");
export const revokeSession = (id: string) => request<void>("DELETE", `/me/sessions/${encodeURIComponent(id)}`);
export const revokeOtherSessions = () => request<{ sessions_ended: number }>("DELETE", "/me/sessions");

// ── Business administration ──────────────────────────────────────────────────────────────

const key = () => (typeof crypto !== "undefined" && "randomUUID" in crypto ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(36).slice(2)}`);

export const getTenant = () => request<MeTenant>("GET", "/tenant");
export const updateTenant = (input: Partial<Pick<MeTenant, "name" | "legal_name" | "gstin" | "billing_address" | "timezone" | "fy_start_month">> & { lock_version: number }) =>
  request<MeTenant>("PATCH", "/tenant", { body: input });
export const getUsage = () => request<Usage>("GET", "/tenant/usage");

export const listMembers = (query: { search?: string; page?: number; per_page?: number } = {}, signal?: AbortSignal) =>
  request<{ data: Member[]; meta: { page: number; per_page: number; total: number; last_page: number } }>("GET", "/users", { query, signal });
export const updateMember = (id: string, input: { role?: string; team?: string | null; status?: "active" | "suspended"; lock_version: number }) =>
  request<Member>("PATCH", `/users/${id}`, { body: input });
export const removeMember = (id: string) => request<void>("DELETE", `/users/${id}`);

export const listInvitations = () => request<{ data: Invitation[] }>("GET", "/invitations");
export const invite = (input: { email: string; role: string; team?: string | null }) => request<Invitation>("POST", "/invitations", { body: input, idempotencyKey: key() });
export const resendInvitation = (id: string) => request<Invitation>("POST", `/invitations/${id}/resend`);
export const revokeInvitation = (id: string) => request<void>("DELETE", `/invitations/${id}`);

export const listRoles = () => request<{ data: RoleInfo[] }>("GET", "/roles");
export const listPermissions = () => request<{ data: Record<string, string[]> }>("GET", "/permissions");

export const listTeams = () => request<{ data: Team[] }>("GET", "/teams");
export const createTeam = (name: string) => request<Team>("POST", "/teams", { body: { name }, idempotencyKey: key() });
export const deleteTeam = (id: string) => request<void>("DELETE", `/teams/${id}`);

export const listApiTokens = () => request<{ data: ApiToken[] }>("GET", "/api-tokens");
export const createApiToken = (input: { name: string; abilities: string[]; expires_in_days?: number }) =>
  request<ApiToken & { token: string }>("POST", "/api-tokens", { body: input, idempotencyKey: key() });
export const revokeApiToken = (id: number) => request<void>("DELETE", `/api-tokens/${id}`);
