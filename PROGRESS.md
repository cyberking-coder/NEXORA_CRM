# NEXORA backend build — progress

Legend: `[ ]` not started · `[~]` in progress · `[x]` done (date, commit). Resume from the first task that isn't `[x]`. Partial work is never marked `[x]`.

## Phase 0 — Audit (no application code)

- [x] Read spec v2.0 and inventory the front end — 2026-12-11
- [x] `docs/AUDIT.md`: route map, API contract, data model, simulated features, gaps, risks, ERD, endpoint list — 2026-12-11
- [x] `docs/DECISIONS.md` (D-001 … D-020, proposed) — 2026-12-11
- [x] `PROGRESS.md` — 2026-12-11 (f110824)
- [x] Owner approval of AUDIT.md and gap decisions — 2026-12-11; recorded as D-021 … D-046

## Phase 1 — Foundation (`phase-1-foundation`)

- [x] Move the Next.js app to `/web`; `netlify.toml` base = `web`; QA matrix unchanged (80/80) — 2026-12-11 (1bb0d4a)
- [x] `NEXT_PUBLIC_DATA_MODE` switch: typed `Backend` contract, sample backend in `lib/mock`, live HTTP client, Demo data banner, live holding screen, live-bundle check — 2026-12-11 (eb7bbfc, this PR)
- [x] `/api` Laravel 12 skeleton, PHP 8.4 target, 11 module providers under `app/Modules` — 2026-12-11 (aff7959)
- [x] Pest (28 tests on MySQL), Larastan level 8, Pint, architecture rules, composer audit — 2026-12-11 (aff7959)
- [x] API conventions: `/api/v1`, problem+json, request ids, security headers, CORS, rate limits — 2026-12-11 (aff7959)
- [x] `/health` and `/health/ready`, `nexora:health` command — 2026-12-11 (aff7959)
- [x] Horizon queues (critical, default, low, integrations, automations, reports, imports, pdf ≤ 2); scheduler in Asia/Kolkata; failed-job alerts — 2026-12-11 (aff7959)
- [x] Sentry, Pulse, Scramble wired and gated by configuration — 2026-12-11 (aff7959)
- [x] `/infra/docker-compose.yml` (API, Horizon, scheduler, nginx, MySQL 8.4 + binlog/GTID, Redis 7, Mailpit, MinIO, ClamAV, render worker, n8n profile) — 2026-12-11 (e38d2b9); validated with `docker compose config`, not yet started (see report)
- [x] Backup script and restore drill; local drill passed — 2026-12-11 (e38d2b9)
- [x] CI: web, api and security jobs — 2026-12-11 (ed73e7a)
- [x] `.env.example` for web and api, every variable documented — 2026-12-11
- [x] `docs/RUNBOOK.md`, `docs/APPROVALS.md`, `docs/features/platform-foundation.md` — 2026-12-11
- [~] Restore drill on staging with managed MySQL (needs staging hosting, APPROVALS #11) — moved to Phase 2 exit
- [~] First `docker compose up` of the full stack (image pulls were rate-limited in the build container) — CI-independent; verify on a developer machine
- [x] Phase 1 report + PR — 2026-12-11

## Phase 2 — Tenancy and identity (`phase-2-tenancy-identity`)

Hosting for this phase: localhost (MySQL 8.4.2, Redis 7, MinIO as S3), D-057.

- [x] Tenants, users, memberships, invitations, plans, limits, usage — 2026-12-11 (ea54e65)
- [x] Sanctum SPA auth: password, email code, Google (awaiting configuration), password reset, TOTP 2FA with recovery codes, session list and revoke — 2026-12-11 (ea54e65)
- [x] Spatie permission (teams = tenant), 7 roles, 86 permissions, `docs/PERMISSIONS.md` generated and checked — 2026-12-11 (ea54e65)
- [x] Fail-closed tenant scope, tenant in queued jobs, cross-tenant suite (20 tests) — 2026-12-11 (ea54e65, 82a8542)
- [x] Personal access tokens with abilities, expiry and plan limit — 2026-12-11 (ea54e65)
- [x] Idempotency-Key middleware and `lock_version` (409 `record.stale`) — 2026-12-11 (ea54e65)
- [x] Filament super-admin panel (separate guard, 2FA, IP allowlist): tenants, failed jobs — 2026-12-11 (44da9c9)
- [x] API tests: 210 passed (2,318 assertions), role matrix 84 cases; Larastan level 8; Pint — 2026-12-11 (82a8542)
- [x] Login, sign-up, password reset, invitation and 2FA screens in the design system — 2026-12-11 (5b9177c)
- [x] `GET /me` session gate, sign out, `can()` in the UI — 2026-12-11 (4fd686d)
- [x] Settings: profile, business + usage, team, security, API tokens — 2026-12-11 (48cfc2e)
- [x] Nonce-based CSP for the web app (D-063) — 2026-12-11 (0701e01)
- [x] Live end-to-end run on localhost (sign up → forced 2FA → settings → invite → sign out → sign in with 2FA), 0 axe violations, no console/CSP errors; QA matrix 80/80 — 2026-12-11
- [x] Restore drill on local MySQL 8.4 with GTID (fixed for GTID, D-069) — 2026-12-11
- [~] Restore drill on managed MySQL in Mumbai with RTO — waits for hosting approval (APPROVALS #11)
- [x] Phase 2 report + PR — 2026-12-11

## Phase 3 — CRM and sales on live data (`phase-3-crm-sales`)

- [x] Companies, contacts, leads (+ convert, merge), tags, followers, custom fields (50 per record type) — 2026-12-12 (2e84067)
- [x] Activities / timeline, tasks, tickets, notifications, @mentions in notes — 2026-12-12 (2e84067)
- [x] Files: presigned PUT to S3/MinIO, verify job (size, magic bytes, ClamAV), 10-minute signed downloads — 2026-12-12 (2e84067)
- [x] Pipelines with configurable stages (≤ 12), deals, fractional position (D-006), forecast — 2026-12-12 (2e84067)
- [x] Assignment rules (round-robin, load, named user; IST working hours), lead scoring, duplicate check + merge — 2026-12-12 (2e84067)
- [~] Segments and saved views: tables only; the API and screens move to a later phase (D-079)
- [x] Import (≤ 50k rows; upload → mapping → preview → queued run → report → 24 h undo; plan contact limit) and queued exports emailed as 24 h links — 2026-12-12 (2e84067, 4e80eaf)
- [x] Bulk changes (inline ≤ 500, queued above) with server undo — 2026-12-12 (2e84067)
- [x] Search (FULLTEXT ngram) and record lookups, dashboard aggregate (cached, gated per section) — 2026-12-12 (2e84067)
- [x] Live bodies for Dashboard, Contacts, Contact detail, Companies, Pipeline, Tasks, search and notifications; DataTable server mode (D-023); record picker; import wizard — 2026-12-12 (2422b00, 155a833)
- [x] Request pressure fixes found by the live E2E: batched refresh, shared in-flight reads, 429 retry for reads, cached completed tasks — 2026-12-12 (6f54e95, 79697f3)
- [x] API tests: 378 passed (6,865 assertions); success, validation, permission and cross-tenant 404 per endpoint; Larastan level 8; Pint — 2026-12-12
- [x] p95 check at 100k contacts (`scripts/perf/crm-load.php`) — 2026-12-12
- [x] Live end-to-end run on localhost (14 steps, 1440 and 390, 0 axe violations, no console errors or 429s); QA matrix 80/80 in sample mode — 2026-12-12
- [x] Phase 3 report + PR — 2026-12-12 (https://github.com/cyberking-coder/NEXORA_CRM/pull/3)

## Phase 4 — Finance (India GST)

- [ ] Products, quotations (versions, public accept link)
- [ ] Invoices: draft → approval → issue (series per FY, `FOR UPDATE`) → send; immutability
- [ ] Credit / debit notes, cancellation rules
- [ ] Payments with allocations, TDS
- [ ] Expenses, vendors, bills
- [ ] PDF (spatie/laravel-pdf, Noto fonts) with full GST fields
- [ ] Finance summary, ageing, reports
- [ ] ≥85% coverage on Finance
- [ ] Phase 4 report + PR

## Phase 5 — Integration framework + Razorpay

- [ ] Integrations table, encrypted credentials, status, "Awaiting configuration"
- [ ] Webhook ingestion (signature, dedupe, store, queue, replay), integration logs
- [ ] Outgoing webhooks + public API keys for n8n
- [ ] Razorpay: payment links, webhooks → payments, reconciliation
- [ ] Settings → Integrations UI
- [ ] Phase 5 report + PR

## Phase 6 — Automation Studio

- [ ] Automations, versions, runs, steps, approvals; loop/depth guards
- [ ] Triggers, conditions, actions, delays; test runs
- [ ] Builder UI with @xyflow/react
- [ ] Templates; ≥85% coverage on Automation
- [ ] Phase 6 report + PR

## Phase 7 — Communication and integrations

- [ ] Inbox: conversations, messages, assignment, notes
- [ ] WhatsApp Cloud API + WATI, templates, 24 h window
- [ ] Email via SES, bounces/complaints
- [ ] Meta Lead Ads, Google Sheets
- [ ] Consents (DPDP), unsubscribe
- [ ] Automatic invoice engine (spec §11)
- [ ] Phase 7 report + PR

## Phase 8 — Events and webinars (Zoom)

- [ ] Events, registrations, public registration page
- [ ] Zoom OAuth, webinar create/sync, registrants, attendance, recordings
- [ ] Phase 8 report + PR

## Phase 9 — Reporting and AI

- [ ] Standard reports, custom reports, schedules
- [ ] AI summary, reply drafts, call summary, next best action (feature-flagged)
- [ ] Phase 9 report + PR

## Phase 10 — Hardening and launch

- [ ] OWASP ASVS L2 checklist, DPDP review
- [ ] Load test, backups + restore drill, monitoring
- [ ] 11 acceptance journeys (spec §17); no mock/simulate/fake in runtime paths
- [ ] Phase 10 report + PR
