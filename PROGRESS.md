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

## Phase 2 — Tenancy and identity

- [ ] Tenants, users, memberships, invitations, plans, limits, usage
- [ ] Sanctum SPA auth, login / OTP / Google / password reset / 2FA, session list
- [ ] Spatie permission (teams = tenant), 7 roles, permission matrix doc
- [ ] Tenant scope + cross-tenant test suite
- [ ] Personal access tokens with abilities; rate limits
- [ ] Problem+json errors, idempotency middleware, lock_version
- [ ] Login screens in the design system; `GET /me` bootstrap; `can()` in UI; nonce-based CSP for the web app (D-056)
- [ ] Restore drill on staging (managed MySQL PITR), record RTO in RUNBOOK
- [ ] Filament super-admin panel (separate guard)
- [ ] Phase 2 report + PR

## Phase 3 — CRM and sales on live data

- [ ] Companies, contacts, leads (+ convert), tags, followers, custom fields
- [ ] Activities / timeline, tasks, notifications, @mentions
- [ ] Documents (presigned S3, signed URLs 10 min)
- [ ] Pipelines, configurable stages, deals, fractional position, forecast
- [ ] Assignment rules, scoring, duplicates + merge, segments, saved views
- [ ] Import (≤50k, queued) and exports
- [ ] Search, dashboard aggregate
- [ ] `lib/api.ts` live bodies for all existing screens; DataTable server mode (if approved)
- [ ] Contract tests per endpoint; p95 check at 100k contacts
- [ ] Phase 3 report + PR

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
