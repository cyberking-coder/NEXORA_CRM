# Feature: tenancy and identity (Phase 2)

## Scope

Businesses (tenants), people and their memberships, roles and permissions, sign-in and
sessions, invitations, API tokens, plan limits, the super-admin panel, and the screens for all
of it. Hosting for this phase: localhost (MySQL 8.4, Redis, MinIO as S3), D-057.

## Acceptance criteria

| # | Criterion | How it is proven | Result |
| --- | --- | --- | --- |
| 1 | Every tenant-owned query is scoped; a query with no tenant fails closed; records can't be created in or moved to another tenant | `tests/Feature/Tenancy/TenantIsolationTest.php` (20 tests) | Pass |
| 2 | Route-model binding, queued jobs and API tokens all run inside the right tenant | `TenantIsolationTest` (jobs on real Redis), `ApiTokensTest` | Pass |
| 3 | 7 roles × 86 permissions from one reviewed file; the matrix is enforced on the API | `config/permissions.php`, `docs/PERMISSIONS.md`, `PermissionMatrixTest` (84 role × endpoint cases) | Pass |
| 4 | Sign-up creates a business on the 14-day Trial with the Owner | `AuthTest`; live end-to-end run | Pass |
| 5 | Sign in with password, email code, or Google; Google shows "Awaiting configuration" without credentials | `AuthTest`; login screenshot | Pass |
| 6 | Owner and Admin must use TOTP 2FA; codes can't be replayed; recovery codes work once | `AuthTest`, `AccountTest`; live run is sent to `/setup-two-factor` | Pass |
| 7 | Lockout after 10 failures for 15 minutes, 429 with Retry-After | `AuthTest` | Pass |
| 8 | Sessions: 8 h idle, 30 days absolute, listed and revocable; password change signs out the others | `AccountTest`; Security screenshot | Pass |
| 9 | Invitations: 7 days, resend, revoke, accept as new or existing user; counted against the user limit | `InvitationsTest`; Team screenshot | Pass |
| 10 | API tokens: abilities ⊆ the owner's role, expiry ≤ 365 days, shown once, plan limit | `ApiTokensTest` | Pass |
| 11 | Business details: GSTIN validated, state code derived; optimistic locking (409 `record.stale`) | `TenantSettingsTest`; live run saves GSTIN 27… → state code 27 | Pass |
| 12 | Idempotency-Key replays the first response and rejects a reused key with a different body | `TenantSettingsTest` (idempotency cases) | Pass |
| 13 | Super-admin panel: separate guard, TOTP, IP allowlist, suspend/activate tenants, retry failed jobs | `AdminPanelTest` | Pass |
| 14 | Suspended tenants are refused (`tenant.suspended`) and the UI says why | `MembersTest`, `TenantSettingsTest`, `AdminPanelTest`; `SessionGate` | Pass |
| 15 | Live web app: nothing renders before `GET /me`; signed-out visits go to `/login?next=`; sign out works | `web/lib/live/session.test.ts`; live end-to-end run | Pass |
| 16 | Nonce-based CSP with no violations | `curl -I` shows the header; live run reports no CSP or console errors | Pass |
| 17 | Design system unchanged; accessibility at zero violations | QA matrix 80/80; axe (WCAG 2.1 AA) on every auth and settings screen in live mode: 0 | Pass |
| 18 | No mock or simulated behaviour in runtime code; live bundle has no sample data | `scripts/ci/check-no-simulation.sh`, `npm run check:live-bundle` | Pass |
| 19 | Backup + binlog restore on MySQL 8.4 with GTID | `infra/scripts/restore-drill.sh`; RUNBOOK §9 | Pass (local); managed-MySQL drill waits for hosting |

## Live end-to-end run (localhost)

API on `localhost:8000` (with a Redis queue worker), web app built with
`NEXT_PUBLIC_DATA_MODE=live`, Chromium driven by Playwright:

1. Signed-out visit to `/contacts` → `/login?next=%2Fcontacts`
2. Sign up "Rao Traders" → the Owner is sent to two-factor set-up
3. Password → QR → code → recovery codes → dashboard
4. All five settings sections render; GSTIN saved, state code 27 shown
5. Invite `ravi@example.test` as Sales rep → listed under pending invitations
6. Sign out from the user menu → `/login`
7. Password + authenticator code (next time step) → dashboard

No console errors, no CSP violations, 0 axe violations.

## Screenshots

| Screen | 1440 | 390 |
| --- | --- | --- |
| Sign in | ![](../phase-2/auth-login-desktop.png) | ![](../phase-2/auth-login-mobile.png) |
| Sign up | ![](../phase-2/auth-signup-desktop.png) | ![](../phase-2/auth-signup-mobile.png) |
| Forgot password | ![](../phase-2/auth-forgot-password-desktop.png) | ![](../phase-2/auth-forgot-password-mobile.png) |

Signed in (1440): [two-factor set-up](../phase-2/setup-two-factor.png),
[two-factor at sign-in](../phase-2/login-two-factor.png),
[profile](../phase-2/settings-profile.png), [business](../phase-2/settings-company.png),
[team](../phase-2/settings-team.png), [team after an invitation](../phase-2/settings-team-invited.png),
[security](../phase-2/settings-security.png), [API tokens](../phase-2/settings-api-tokens.png).
