/**
 * The signed-in session in live mode. SessionGate loads it once (GET /me, plus the member list
 * when the role may see it) before any screen renders, so the synchronous `currentUser()` and
 * `teamMembers()` of the data layer can read it.
 */
import { ApiError } from "@/lib/api-core";
import type { Role, TeamMember } from "@/lib/types";
import { getMe, listMembers, type Me, type Member } from "@/lib/live/account";

let me: Me | null = null;
let team: TeamMember[] = [];

const toRole = (role: string | null | undefined): Role => (role ?? "Read-only") as Role;

function memberFromMe(m: Me): TeamMember {
  return { id: m.user.id, name: m.user.name, email: m.user.email, role: toRole(m.membership?.role), target: 0 };
}

export function memberFromApi(m: Member): TeamMember {
  return { id: m.id, name: m.name, email: m.email, role: toRole(m.role), target: 0 };
}

export async function loadSession(signal?: AbortSignal): Promise<Me> {
  const next = await getMe(signal);
  me = next;
  team = [memberFromMe(next)];
  // Business routes refuse a session that still has to set up two-factor; the gate sends it there.
  const blocked = next.two_factor_required && !next.user.two_factor_enabled;
  if (next.tenant && !blocked && next.permissions.includes("users.view")) {
    const page = await listMembers({ per_page: 100 }, signal);
    team = page.data.filter((m) => m.status === "active").map(memberFromApi);
  }
  return next;
}

export function session(): Me | null {
  return me;
}

export function requireSession(): Me {
  if (!me) throw new ApiError("You need to sign in.", "unauthenticated");
  return me;
}

export function sessionUser(): TeamMember {
  return memberFromMe(requireSession());
}

export function sessionTeam(): TeamMember[] {
  requireSession();
  return team;
}

export function clearSession() {
  me = null;
  team = [];
}
