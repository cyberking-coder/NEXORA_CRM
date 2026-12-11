# NEXORA backend build — progress

Legend: `[ ]` not started · `[~]` in progress · `[x]` done (date, commit). Resume from the first task that isn't `[x]`. Partial work is never marked `[x]`.

## Phase 0 — Audit (no application code)

- [x] Read spec v2.0 and inventory the front end — 2026-12-11
- [x] `docs/AUDIT.md`: route map, API contract, data model, simulated features, gaps, risks, ERD, endpoint list — 2026-12-11
- [x] `docs/DECISIONS.md` (D-001 … D-020, proposed) — 2026-12-11
- [x] `PROGRESS.md` — 2026-12-11 (f110824)
- [x] Owner approval of AUDIT.md and gap decisions — 2026-12-11; recorded as D-021 … D-046

## Phase 1 — Foundation (`phase-1-foundation`)

- [ ] Move the Next.js app to `/web`; `netlify.toml` base = `web`; QA matrix unchanged
- [ ] `/api` Laravel 12 skeleton, PHP 8.4, module folders under `app/Modules`
- [ ] Pest, Larastan level 8, Pint, composer audit
- [ ] `/infra/docker-compose.yml` (php-fpm, nginx, mysql 8.4, redis 7, horizon, scheduler, mailpit, minio, n8n, pdf worker)
- [ ] Horizon queues (critical, default, integrations, automations, reports, low); scheduler in Asia/Kolkata
- [ ] `/health` and `/health/ready`
- [ ] Sentry wiring (env-gated)
- [ ] CI: web (lint, typecheck, vitest, QA in mock mode) + api (pint, larastan, pest) + secret scan
- [ ] `.env.example` for web and api, every variable documented
- [ ] `docs/RUNBOOK.md` local setup
- [ ] `NEXT_PUBLIC_DATA_MODE` switch in `lib/api.ts`; mock moved to `lib/mock/api.ts`
- [ ] Phase 1 report + PR

## Phase 2 — Tenancy and identity

- [ ] Tenants, users, memberships, invitations, plans, limits, usage
- [ ] Sanctum SPA auth, login / OTP / Google / password reset / 2FA, session list
- [ ] Spatie permission (teams = tenant), 7 roles, permission matrix doc
- [ ] Tenant scope + cross-tenant test suite
- [ ] Personal access tokens with abilities; rate limits
- [ ] Problem+json errors, idempotency middleware, lock_version
- [ ] Login screens in the design system; `GET /me` bootstrap; `can()` in UI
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
