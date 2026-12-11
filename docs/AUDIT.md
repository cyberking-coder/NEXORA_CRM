# NEXORA — Phase 0 repository audit

Status: **awaiting approval**. No application code was changed in Phase 0.
Audited commit: `f49e042` on `claude/beautiful-carson-akla0n` (the repository's default and only branch).
Spec: _NEXORA CRM — Backend, Automation and Integration Build Specification v2.0_.

---

## 1. Current state in one paragraph

The repository is a front-end-only Next.js 15 / React 19 / TypeScript / Tailwind 3 app, deployed to Netlify. All data comes from `lib/api.ts`, an in-memory mock API over `lib/mock/seed.ts`. The seed is a deterministic generator: 6 users, 60 companies, 1,240 contacts, ~45 deals, ~340 invoices, payments, 12 tasks, documents, tickets and notifications. There is no server code, database, authentication, file storage or outbound integration. Every component reads and writes through `lib/api.ts`, which makes it a clean seam for the backend: most function bodies can be replaced without touching components. **The exceptions are listed in §8, and they need your approval.**

| Area         | Today                                                                                         |
| ------------ | --------------------------------------------------------------------------------------------- |
| Routes       | 14 pages under `app/(app)` + `app/not-found.tsx`                                              |
| API surface  | 37 exported functions/constants in `lib/api.ts` (27 async calls, 6 sync helpers, 4 utilities) |
| Domain types | 14 interfaces/enums in `lib/types.ts`                                                         |
| Client state | 4 `localStorage` keys (sidebar, contacts columns, density, saved views) + `nexora.recent`     |
| Tests        | Vitest (11, formatting), Playwright + axe QA matrix (80 runs, 0 violations)                   |
| QA overrides | `?state=loading\|empty\|error\|forbidden`, `?fail=1` (mutations)                              |

---

## 2. Route map

| Route                                      | View component                                                                       | `lib/api.ts` functions used                                                                                                                                          |
| ------------------------------------------ | ------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `/`                                        | `components/dashboard/dashboard-view.tsx`                                            | `getDashboard`, `setTaskDone`, `currentUser`                                                                                                                         |
| `/contacts`                                | `components/contacts/contacts-view.tsx` (+ `import-modal.tsx`)                       | `listContacts`, `bulkUpdateContacts`, `restoreContactFields`, `deleteContacts`, `restoreContacts`, `createContact` (import loop), `currentUser`                      |
| `/contacts/[id]`                           | `components/contacts/contact-detail-view.tsx` (+ `composer.tsx`, `inline-field.tsx`) | `getContact`, `updateContact`, `deleteContacts`, `restoreContacts`, `regenerateSummary`, `uploadDocuments`, `addActivity`, `companyOptions`, `teamMembers`           |
| `/companies`                               | `components/companies/companies-view.tsx`                                            | `listCompanies`                                                                                                                                                      |
| `/pipeline`                                | `components/pipeline/pipeline-view.tsx`, `deal-card.tsx`                             | `listDeals`, `moveDeal`, `weightedForecast`                                                                                                                          |
| `/tasks`                                   | `components/tasks/tasks-view.tsx`                                                    | `listTasks`, `setTaskDone`, `currentUser`                                                                                                                            |
| `/finance`                                 | `components/finance/finance-view.tsx`, `invoice-drawer.tsx`, `invoice-actions.tsx`   | `getFinance`, `getInvoice`, `setInvoiceStatus`, `duplicateInvoice`, `sendReminder`, `recordPayment`                                                                  |
| `/finance/payments`                        | `components/finance/payments-view.tsx`                                               | `getFinance`, `resolveRange`                                                                                                                                         |
| `/finance/expenses`                        | `components/finance/expenses-view.tsx`                                               | `getFinance`                                                                                                                                                         |
| `/inbox`, `/reports`, `/settings`, `/help` | `components/placeholder/module-placeholder.tsx`                                      | —                                                                                                                                                                    |
| `/dev/components`                          | `components/dev/component-showcase.tsx`                                              | —                                                                                                                                                                    |
| Shell (all pages)                          | `components/shell/*`                                                                 | `currentUser`, `listTasks` (badge), `listNotifications`, `markNotificationsRead`, `search`                                                                           |
| Create flows (all pages)                   | `components/forms/*` via `CreateProvider`                                            | `createContact`, `createDeal`, `createInvoice`, `recordPayment`, `createTask`, `contactOptions`, `companyOptions`, `teamMembers`, `getFinance` (open-invoice picker) |

---

## 3. API contract inventory

Legend for **Shape change**:

- **None:** the body can be replaced as is.
- **Adapter:** the server shape differs but `lib/api.ts` converts it; components are unchanged.
- **⚠ Signature:** callers must change (see §8).

### 3.1 Reads

| Function              | Input → output                                                                                                                                             | Replacement endpoint(s)                                                                                                                                       | Shape change                                                                                                                                    |
| --------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| `getDashboard(range)` | `DateRange` → `DashboardData` (KPIs + sparklines, 12-mo series, stages, funnel, top source, 5 outstanding invoices, 6 activities, 5 tasks, team vs target) | `GET /dashboard?range=&from=&to=` (one aggregate, cached 5 min per tenant)                                                                                    | Adapter (money strings → numbers)                                                                                                               |
| `listContacts()`      | — → `{contacts: ContactRow[] (ALL), team, companies, tags}`                                                                                                | `GET /contacts` (cursor, `filter[*]`, `sort`), `GET /users`, `GET /tags`, `GET /contacts/counts` (saved-view tab counts)                                      | **⚠ Signature**: today it loads every contact and filters, sorts and paginates in the browser. That's impossible at 100k contacts.              |
| `getContact(id)`      | ID → `ContactDetail` (contact, company, deals, activities, documents, invoices, tickets, owner, followers, team)                                           | `GET /contacts/{id}?include=company,owner,followers` + `GET /contacts/{id}/timeline` (cursor) + `/deals`, `/documents`, `/invoices`, `/tickets` sub-resources | Adapter: `lib/api.ts` fans out in parallel and assembles `ContactDetail`; the timeline gets real cursor paging behind the existing "Load more". |
| `listDeals(pipeline)` | `Pipeline` name → `{deals (ALL in pipeline), team}`                                                                                                        | `GET /pipelines`, `GET /pipelines/{id}/stages`, `GET /deals?filter[pipeline]=&filter[open]=1` + `GET /deals?filter[stage]=won\|lost&page[size]=50`            | **⚠ Signature**: pipelines and stages become configurable records, not the `Pipeline`/`DealStage` string unions.                                |
| `getFinance(range)`   | `DateRange` → KPIs, monthly series, ageing, **all** invoices, **all** payments                                                                             | `GET /finance/summary?range=`, `GET /invoices` (cursor, `filter[status]`, `q`), `GET /payments` (cursor, `filter[method]`, date range)                        | **⚠ Signature**: same unbounded-list problem as contacts.                                                                                       |
| `getInvoice(id)`      | ID → `{invoice, payments, company, contact}`                                                                                                               | `GET /invoices/{id}?include=items,payments,customer`                                                                                                          | Adapter                                                                                                                                         |
| `listCompanies()`     | — → `CompanyRow[]` (with counts)                                                                                                                           | `GET /companies` (cursor, `q`)                                                                                                                                | ⚠ Signature (paging)                                                                                                                            |
| `listTasks()`         | — → `TaskItem[]`                                                                                                                                           | `GET /tasks?filter[assignee]=me&filter[status]=open`                                                                                                          | Adapter (paging added later)                                                                                                                    |
| `listNotifications()` | — → `AppNotification[]`                                                                                                                                    | `GET /notifications`                                                                                                                                          | None                                                                                                                                            |
| `search(term)`        | string → `{contacts≤5, deals≤4, invoices≤4}`                                                                                                               | `GET /search?q=`                                                                                                                                              | None                                                                                                                                            |

### 3.2 Writes

| Function                                       | Input → output                                                   | Replacement endpoint                                                                                            | Shape change                                                                                                                                                                            |
| ---------------------------------------------- | ---------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `createContact(input)`                         | `NewContactInput` → `ContactRow`; duplicate email → `validation` | `POST /contacts` (422 `contact.duplicate` with match IDs)                                                       | Adapter + `lock_version`                                                                                                                                                                |
| `updateContact(id, patch)`                     | `ContactPatch` → `ContactRow`                                    | `PATCH /contacts/{id}` with `lock_version`; 409 on conflict                                                     | Adapter: `lib/api.ts` keeps the last-seen `lock_version` per record; a 409 surfaces as "Changed by someone else — reload".                                                              |
| `bulkUpdateContacts(ids, patch \| {addTag})`   | → previous values (for Undo)                                     | `POST /contacts/bulk-update` → `{previous}`                                                                     | None                                                                                                                                                                                    |
| `restoreContactFields(previous)`               | → `true`                                                         | `POST /contacts/bulk-restore`                                                                                   | None                                                                                                                                                                                    |
| `deleteContacts(ids)`                          | → `{contact, index}[]` (for Undo)                                | `POST /contacts/bulk-delete` (soft delete) → IDs                                                                | Adapter: Undo becomes `POST /contacts/bulk-restore-deleted`; `index` no longer matters.                                                                                                 |
| `restoreContacts(removed)`                     | → `true`                                                         | `POST /contacts/bulk-restore-deleted`                                                                           | Adapter                                                                                                                                                                                 |
| `addActivity(contactId, type, body)`           | → `ActivityItem`                                                 | `POST /contacts/{id}/activities` (mentions parsed server-side → notifications)                                  | None                                                                                                                                                                                    |
| `uploadDocuments(contactId, files{name,size})` | → doc metadata (no file sent)                                    | `POST /contacts/{id}/documents/presign` → PUT to S3 → `POST /contacts/{id}/documents`                           | **⚠ Signature**: needs the `File` objects, not `{name,size}`.                                                                                                                           |
| `regenerateSummary(contactId)`                 | → string                                                         | `POST /contacts/{id}/ai-summary` (feature-flagged, Phase 9)                                                     | None; returns 403 `feature.disabled` until enabled                                                                                                                                      |
| `moveDeal(id, stage, index, extra)`            | → `DealCard`                                                     | `POST /deals/{id}/move` `{stage_id, before_id \| after_id, value?, close_date?, lost_reason?, lock_version}`    | Adapter (index → neighbour IDs; D-006)                                                                                                                                                  |
| `createDeal(input)`                            | `NewDealInput` → `DealCard`                                      | `POST /deals`                                                                                                   | Adapter (pipeline/stage IDs)                                                                                                                                                            |
| `createInvoice(input)`                         | `NewInvoiceInput` (`send: boolean`) → `InvoiceRow` with a number | `POST /invoices` (draft, **no number**) then `POST /invoices/{id}/issue` and `POST /invoices/{id}/send`         | Adapter. Visible change: drafts show "Draft", not a number (spec §8).                                                                                                                   |
| `setInvoiceStatus(id, status)`                 | → `{invoice, previous}`                                          | Replaced by intent endpoints: `/request-approval`, `/approve`, `/reject`, `/issue`, `/send`, `/cancel` (reason) | **⚠ Signature**: generic status setting is not allowed for financial documents. The "Undo cancel" toast is removed: cancellation is irreversible, and paid invoices need a credit note. |
| `duplicateInvoice(id)`                         | → `InvoiceRow`                                                   | `POST /invoices/{id}/duplicate` (new draft)                                                                     | None                                                                                                                                                                                    |
| `sendReminder(id, channel)`                    | → `{to}` (only writes an activity)                               | `POST /invoices/{id}/reminders` `{channel}` (Idempotency-Key)                                                   | None; fails with `integration.awaiting_configuration` until WhatsApp/email are connected                                                                                                |
| `recordPayment(input)`                         | `RecordPaymentInput` → `PaymentRow`                              | `POST /payments` `{allocations:[{invoice_id, amount}], method, reference, date, tds_amount?}` (Idempotency-Key) | Adapter (single allocation from today's form)                                                                                                                                           |
| `setTaskDone(id, done)`                        | → `TaskItem`                                                     | `PATCH /tasks/{id}` `{done}`                                                                                    | None                                                                                                                                                                                    |
| `createTask(input)`                            | → `TaskItem`                                                     | `POST /tasks`                                                                                                   | None                                                                                                                                                                                    |
| `markNotificationsRead(ids?)`                  | → `true`                                                         | `POST /notifications/read`                                                                                      | None                                                                                                                                                                                    |

### 3.3 Synchronous helpers (problem area)

| Helper                               | Used by                                                       | Plan                                                                                                                                                                                   |
| ------------------------------------ | ------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `currentUser()`                      | 8 components                                                  | Served from a session cache filled by `GET /me` once at app start (inside `AppShell`, before children render). The signature stays synchronous.                                        |
| `teamMembers()`                      | forms, composer                                               | Same session cache (`GET /users?filter[active]=1`, ≤ plan user limit).                                                                                                                 |
| `contactOptions()`                   | deal, invoice and task forms (`Select` over **all** contacts) | **⚠ Signature**: can't be synchronous over 100k contacts. Needs an async searchable picker (`GET /contacts?q=&page[size]=20`).                                                         |
| `companyOptions()`                   | contact form, contact detail                                  | Same as `contactOptions` (async picker).                                                                                                                                               |
| `resolveRange()`, `monthlyFinance()` | payments view, dashboard internals                            | `resolveRange` stays client-side for labels only; the server owns period maths (spec §14: month-to-date vs the same days of the previous period, which today's logic already matches). |
| `weightedForecast(deals)`            | pipeline header                                               | Server returns `forecast.weighted` with the deal list (stage probabilities become configurable).                                                                                       |
| `invoiceTotals()` (types.ts)         | drawer, PDF, forms                                            | The server is authoritative (DECIMAL, per-line rounding, round-off line). The client keeps it only for the live preview in the New invoice form, labelled as an estimate.              |

### 3.4 Infrastructure in `lib/api.ts`

- `query`/`mutate` wrappers, `ApiError` (`network|forbidden|not_found|validation`), `subscribe`/`emitChange`, latency, QA overrides.
- Live mode keeps `subscribe`/`emitChange`, so local refetch-after-mutation still works. `ApiError` gains `conflict` (409), `rate_limited` (429), `unauthenticated` (401 → redirect to `/login`) and carries the problem+json `code`, `detail` and field `errors`.
- `NEXT_PUBLIC_DATA_MODE=mock` keeps today's file path exactly (moved to `lib/mock/api.ts`). `live` routes to `lib/api-client.ts` (generated from OpenAPI). QA screenshots keep working in mock mode.

---

## 4. Data model inventory (TypeScript → MySQL)

Every table below has `id` (BIGINT, internal), `ulid` (CHAR(26), public, unique), `tenant_id` (indexed, first in composite indexes), `created_by`, `updated_by`, timestamps, `deleted_at` where sensible, and `lock_version` on user-editable records.

| TS type                                                               | Target table(s)                                                                            | New fields / changes                                                                                                                                                                                                                                                                                                                                                                 |
| --------------------------------------------------------------------- | ------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `TeamMember`                                                          | `users`, `memberships`, `sales_targets`                                                    | `role` moves to spatie roles (7 roles vs 4 today); `target` becomes `sales_targets` (user, period, amount); 2FA, last login, status                                                                                                                                                                                                                                                  |
| `Role`                                                                | spatie `roles`/`permissions` (teams = tenant)                                              | `Admin`, `Support` and `Read-only` added; permission matrix in docs                                                                                                                                                                                                                                                                                                                  |
| `Company`                                                             | `companies`                                                                                | `legal_name`, `billing_address` (JSON: line1, line2, city, state, state_code, pincode), `gstin` nullable + validated, `pan`, `website`, `owner_id`, custom fields                                                                                                                                                                                                                    |
| `Contact`                                                             | `contacts`, `contact_followers`, `taggables`, `custom_field_values`                        | `first_name`/`last_name` (UI shows `name`), phone E.164, email lower-cased + `email_status` (valid/bounced/complained), `lifecycle_stage`, UTM fields, `score` + band, consents (relation), `ai_summary` + `ai_summary_at`                                                                                                                                                           |
| `ContactStatus`                                                       | `contacts.lifecycle_stage` + `leads.status`                                                | See gap G-1 (leads vs contacts)                                                                                                                                                                                                                                                                                                                                                      |
| `LeadSource`                                                          | `lead_sources` (seeded, tenant-extendable)                                                 | Adds IndiaMART, Webinar (spec §7)                                                                                                                                                                                                                                                                                                                                                    |
| — (new)                                                               | `leads`                                                                                    | status, source, UTM, score, owner, `converted_contact_id/company_id/deal_id`, `converted_at`                                                                                                                                                                                                                                                                                         |
| `Deal`                                                                | `deals`, `deal_products`                                                                   | `pipeline_id`, `stage_id`, `position` (DECIMAL ordering, D-006), `currency`, `forecast_category`, `first_touch`/`last_touch` attribution, `won_at`/`lost_at`, `lost_reason_id`                                                                                                                                                                                                       |
| `Pipeline`, `DealStage`, `DEAL_STAGE_PROBABILITY`, `DEAL_STAGE_LABEL` | `pipelines`, `deal_stages`                                                                 | Stage: name, `kind` (open/won/lost), order, probability, required fields, rotting days (D-007)                                                                                                                                                                                                                                                                                       |
| `LOST_REASONS`                                                        | `lost_reasons` (seeded)                                                                    | Tenant-editable                                                                                                                                                                                                                                                                                                                                                                      |
| `Priority`                                                            | `deals.priority` ENUM                                                                      | —                                                                                                                                                                                                                                                                                                                                                                                    |
| `Activity`, `ActivityType`                                            | `activities` (polymorphic subject)                                                         | Types add `webinar`, `audit`, `stage_change`, `system`; `subject_type/id`, `channel_message_id`, `metadata` JSON; also unions audit log entries in the timeline                                                                                                                                                                                                                      |
| `Task`                                                                | `tasks`                                                                                    | `subject_type/id` (contact/deal/lead/invoice), `priority`, `completed_at`, `completed_by`, `source` (manual/automation)                                                                                                                                                                                                                                                              |
| `Invoice`, `InvoiceStatus`                                            | `invoices`, `invoice_series`                                                               | `invoice_series_id`, `number` NULL until issued, `fy`, `place_of_supply_state_code`, `supply_type` (intra/inter/export/SEZ), `reverse_charge`, `round_off`, `taxable/cgst/sgst/igst/total` DECIMAL, `status` (adds Needs details, Pending approval, Issued), `issued_at`, `cancelled_reason`, `pdf_path`, `deal_id`, `quotation_id`, customer snapshot (name/address/GSTIN at issue) |
| `LineItem`                                                            | `invoice_items`                                                                            | `product_id`, `sac_or_hsn`, `unit`, `qty` DECIMAL(12,3), `rate`, `discount_pct`, `gst_rate` DECIMAL(5,2), per-line tax amounts                                                                                                                                                                                                                                                       |
| `InvoiceTotals`                                                       | columns on `invoices` (server-computed)                                                    | `round_off`, `amount_in_words` (rendered)                                                                                                                                                                                                                                                                                                                                            |
| `Payment`, `PaymentMethod`                                            | `payments`, `payment_allocations`, `tds_entries`                                           | Payment → many invoices; `gateway`, `gateway_payment_id` (unique), `status`, `tds_amount`                                                                                                                                                                                                                                                                                            |
| `MonthlyFinance`                                                      | derived from `payments` + `expenses`                                                       | `expenses` table replaces the monthly totals (category, vendor, GST input, receipt)                                                                                                                                                                                                                                                                                                  |
| `DocumentFile`                                                        | `documents`                                                                                | polymorphic `attachable`, `disk_path`, `mime`, `sha256`, `scan_status`                                                                                                                                                                                                                                                                                                               |
| `Ticket`                                                              | — (no spec module)                                                                         | Gap G-9                                                                                                                                                                                                                                                                                                                                                                              |
| `AppNotification`                                                     | Laravel `notifications` (database channel)                                                 | `type`, `data` JSON, `read_at`                                                                                                                                                                                                                                                                                                                                                       |
| `localStorage` saved views / columns / density                        | `saved_views` (tenant, owner, object, filters JSON, shared_with_roles), `user_preferences` | Moves server-side so views follow the user across devices                                                                                                                                                                                                                                                                                                                            |

New tables with no TS equivalent come from the spec: `tenants`, `tenant_settings`, `invitations`, `plans`, `tenant_usage`, `segments`, `custom_field_definitions`, `external_ids`, `products`, `quotations`, `quotation_items`, `credit_notes`, `debit_notes`, `vendors`, `bills`, `integrations`, `webhook_endpoints`, `webhook_events`, `integration_logs`, `automations`, `automation_versions`, `automation_runs`, `automation_run_steps`, `automation_approvals`, `events`, `event_registrations`, `event_recordings`, `conversations`, `messages`, `consents`, `message_templates`, `imports`, `exports`, `idempotency_keys`, `assignment_rules`, `scoring_rules`, `reports`, `report_schedules`, plus spatie `activity_log`.

---

## 5. Simulated features (must become real or say "Awaiting configuration")

| #    | Feature                          | Where                                                       | What it does today                                    | Real implementation (phase)                                                            |
| ---- | -------------------------------- | ----------------------------------------------------------- | ----------------------------------------------------- | -------------------------------------------------------------------------------------- |
| S-1  | Whole data layer                 | `lib/api.ts`, `lib/mock/seed.ts`                            | In-memory seed, random latency                        | Laravel API + MySQL (P3–P4); mock kept only behind `DATA_MODE=mock`                    |
| S-2  | Payment reminder                 | `sendReminder`                                              | Writes an activity; nothing is sent                   | WhatsApp template / email via providers (P7); "Awaiting configuration" until connected |
| S-3  | AI summary                       | `regenerateSummary`                                         | Template string                                       | AI provider behind feature flag (P9)                                                   |
| S-4  | Document upload                  | `uploadDocuments`, composer attach, Documents tab drop zone | Stores name and size only; file discarded             | Presigned S3 upload, MIME sniff, virus-scan hook, signed URLs (P3)                     |
| S-5  | Invoice PDF                      | `lib/pdf.ts` (client, Helvetica, "Rs.")                     | Browser-generated, missing mandatory GST fields       | spatie/laravel-pdf + Noto fonts, full GST layout (P4)                                  |
| S-6  | Invoice numbering                | `createInvoice`/`duplicateInvoice`                          | Assigned at draft creation                            | Series per FY, assigned at issue with row lock (P4)                                    |
| S-7  | CSV import                       | `import-modal.tsx`                                          | Parses in browser, then calls `createContact` per row | Server import with mapping, preview, queued job, report (P3)                           |
| S-8  | CSV export                       | contacts, invoices, payments                                | Browser download of loaded rows                       | Queued export respecting permissions; emailed link valid 24 h (P3)                     |
| S-9  | Merge duplicates                 | `MergeModal`                                                | Always shows "No likely duplicates"                   | Duplicate detection + merge endpoint (P3)                                              |
| S-10 | Notifications                    | seed, `notifications-menu.tsx`                              | Static list                                           | Laravel notifications + polling (P2/P3)                                                |
| S-11 | Sign out / profile               | `user-menu.tsx`                                             | Toast only                                            | Sanctum logout, session list (P2)                                                      |
| S-12 | @mentions                        | composer                                                    | Inserted as text                                      | Parsed server-side → notification (P3)                                                 |
| S-13 | Search                           | `search`                                                    | Substring over memory                                 | `GET /search` (P3)                                                                     |
| S-14 | Support tickets tab              | contact detail                                              | Static seed                                           | Gap G-9                                                                                |
| S-15 | Saved views, column prefs        | `localStorage`                                              | Per browser                                           | `saved_views`, `user_preferences` (P3)                                                 |
| S-16 | "Send invoice" / Create and send | invoice form, drawer                                        | Status flips to Sent                                  | `Sent` only after provider accepts (P5/P7)                                             |
| S-17 | Followers, team targets          | seed                                                        | Static                                                | `contact_followers`, `sales_targets` (P3)                                              |

Runtime rule (spec rule 5) after P3: `grep -rniE "mock|simulate|fake" web/lib web/components api/app` returns hits only in `web/lib/mock/**` (allowed, mock mode) and tests.

---

## 6. Gaps between the front end and the spec

Items marked **needs approval** touch a frozen area (component props, UX behaviour or tokens; rule 6). Nothing below has been changed.

| ID   | Gap                                                                                                                                                                                       | Proposal                                                                                                                                                                                                                                                                                                    | Approval                                                                    |
| ---- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------- |
| G-1  | **Leads vs contacts.** The UI has one Contacts object whose status runs New → Contacted → Qualified → Proposal → Customer → Lost. The spec has a separate `leads` object with conversion. | Add a **Leads** page (`/leads`) in the Sales group, reusing the Contacts list components. It shows statuses New, Contacted, Qualified and Unqualified, with a Convert action. Contacts keeps lifecycle stages Prospect, Customer and Churned. Existing "New/Contacted" seed rows become leads in mock mode. | **needs approval** (new page + status sets change)                          |
| G-2  | **Unbounded lists.** `listContacts`, `getFinance`, `listCompanies` and `listDeals` return everything, and `DataTable` pages and sorts in the browser.                                     | Add a server mode to `DataTable` (props: `rowCount`, `onPaginationChange`, `onSortingChange`, `manual*`), the TanStack-supported pattern. The client mode stays for small lists. The visuals are identical.                                                                                                 | **needs approval** (component props added)                                  |
| G-3  | **Synchronous pickers over all contacts and companies** (`contactOptions`, `companyOptions`).                                                                                             | New async `ContactPicker`/`CompanyPicker`, built from the existing `OptionPicker` (cmdk), with debounced server search. The forms swap their `Select` for the picker.                                                                                                                                       | **needs approval** (form internals)                                         |
| G-4  | **Configurable pipelines and stages.** The front end hard-codes 6 stages, a Lost rail and stage labels.                                                                                   | Stages come from the API with `kind`. Kanban renders N columns; Won/Lost behaviour keys off `kind`. Board design is unchanged.                                                                                                                                                                              | **needs approval** (pipeline internals; no prop changes outside the module) |
| G-5  | **Invoice lifecycle.** The UI has 6 statuses and a generic status setter, plus "Undo cancel".                                                                                             | Add Needs details, Pending approval and Issued to the badge map using **existing** tones. Drawer actions become Approve, Reject, Issue, Send and Cancel (with reason). Undo is removed from Cancel.                                                                                                         | **needs approval** (behaviour change)                                       |
| G-6  | **Uploads need the real file.**                                                                                                                                                           | `uploadDocuments(contactId, files: File[])`, with upload progress shown in the existing composer and Documents tab.                                                                                                                                                                                         | **needs approval** (signature)                                              |
| G-7  | **CSV import becomes a 4-step server flow** (upload → map → preview → queued report).                                                                                                     | Extend `ImportContactsModal` into a stepped modal using existing Modal and Table components.                                                                                                                                                                                                                | needs approval (UX change)                                                  |
| G-8  | **Custom fields** have no UI.                                                                                                                                                             | A Settings → Custom fields page, rendered in the contact and deal "Details" card with the existing `InlineField`.                                                                                                                                                                                           | New module (allowed); confirm scope                                         |
| G-9  | **Support tickets** appear in contact detail but have no spec.                                                                                                                            | Option A: keep the tab, empty state "Ticketing isn't set up". Option B: build a minimal `tickets` module in Phase 3.                                                                                                                                                                                        | **decision needed**                                                         |
| G-10 | **Login screen** doesn't exist.                                                                                                                                                           | `/login`, `/forgot-password`, `/accept-invite`, `/2fa` in the design system (allowed by spec).                                                                                                                                                                                                              | —                                                                           |
| G-11 | **Money in JSON as strings.** The UI formats numbers.                                                                                                                                     | `lib/api.ts` converts decimal strings to `number` for display only. DECIMAL(15,2) ≤ 9.99e12 is exact in a double, so display is safe. No money arithmetic in the browser except the labelled invoice-form preview.                                                                                          | Decision D-003                                                              |
| G-12 | **Expenses** exist only as monthly totals in the UI.                                                                                                                                      | Phase 4 adds an expenses list and form; the existing chart reads real data.                                                                                                                                                                                                                                 | New module (allowed)                                                        |
| G-13 | **Real-time.** Another user's change isn't seen until refresh.                                                                                                                            | Refetch on window focus + 60 s polling for notifications and task badge. Websockets (Laravel Reverb) deferred (D-008).                                                                                                                                                                                      | Decision                                                                    |
| G-14 | **Roles.** The UI knows 4 roles; the spec has 7 plus permission-based UI hiding.                                                                                                          | `GET /me` returns `permissions[]`; components hide actions with a `can()` helper. Pages without access show the existing `NoPermission` state.                                                                                                                                                              | —                                                                           |
| G-15 | **Contact names.** The UI uses a single `name`; the spec's lead/contact forms and WhatsApp templates benefit from first/last.                                                             | Store `first_name`/`last_name`; API also returns `name`.                                                                                                                                                                                                                                                    | —                                                                           |

---

## 7. Risks

| #    | Risk                                                                                                                                                                                                       | Impact                               | Mitigation                                                                                                                                                                                                                         |
| ---- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| R-1  | **Cookie auth can't work on `*.netlify.app`.** `netlify.app` is on the Public Suffix List, so a Netlify subdomain and an API domain can never share a registrable domain for Sanctum SPA cookies.          | Live mode blocked on the current URL | A custom domain is required (e.g. `app.nexora.in` → Netlify, `api.nexora.in` → backend) before Phase 3 goes live. Mock mode keeps working on the Netlify URL.                                                                      |
| R-2  | **Meta app review** (`leads_retrieval`, `pages_manage_metadata`, `pages_show_list`) and **WhatsApp Business verification** take days to weeks and need a business website, privacy policy and screencasts. | Phase 7 delay                        | Start applications during Phase 3; steps documented in RUNBOOK.md.                                                                                                                                                                 |
| R-3  | **Zoom** webinar APIs need the tenant's Pro + Webinar add-on. A _published_ multi-tenant Zoom app needs Marketplace review.                                                                                | Phase 8 delay                        | Develop against an unlisted app on a test account; submit for review early.                                                                                                                                                        |
| R-4  | **Razorpay per-tenant credentials.** Each business needs its own KYC'd Razorpay account.                                                                                                                   | Onboarding friction                  | v1: tenant pastes Key ID/Secret + webhook secret (encrypted). Later: Razorpay Partner OAuth (D-011).                                                                                                                               |
| R-5  | **Monorepo move** (`/web`) changes the Netlify base directory, and every open link to file paths changes.                                                                                                  | Broken deploy if missed              | Phase 1 updates `netlify.toml` (`base = "web"`) in the same commit as `git mv`; history is preserved.                                                                                                                              |
| R-6  | **PDF rendering** needs headless Chrome in the PHP container (Browsershot).                                                                                                                                | Image size, memory                   | Dedicated `pdf` queue worker image with Chromium; renders are queued and cached in S3.                                                                                                                                             |
| R-7  | **Kanban reorder at scale.** Integer order renumbering rewrites whole columns.                                                                                                                             | Lock contention                      | Fractional `position` with periodic rebalance (D-006).                                                                                                                                                                             |
| R-8  | **Front-end freeze vs required signature changes** (§6 G-1…G-7).                                                                                                                                           | Scope ambiguity                      | Approve or reject each gap now; rejected items are listed as known gaps.                                                                                                                                                           |
| R-9  | **Paid services** (VPS or Laravel Cloud, managed MySQL, S3, SES, Sentry, domain, WhatsApp/Meta fees).                                                                                                      | Cost; rule 6 requires asking         | Itemised in §11; nothing paid is added without approval. Local dev uses Docker equivalents (MinIO, Mailpit).                                                                                                                       |
| R-10 | **Scope size.** 10 phases, 11 modules, 6 providers.                                                                                                                                                        | Long timeline                        | Strict phase gates; Phase 3 moves the existing screens to live before new modules are built.                                                                                                                                       |
| R-11 | **DPDP Act 2023** consent and erasure obligations conflict with immutable financial records.                                                                                                               | Compliance                           | Erasure anonymises personal fields on contacts and activities, while issued invoices keep the customer snapshot under the statutory retention exemption (GST: 72 months from the annual-return due date). Documented in DECISIONS. |

---

## 8. Proposed ERD

Split by module for readability. `tenant_id`, audit columns, `ulid` and soft-delete columns are omitted from the diagrams but present on every tenant-owned table.

### 8.1 Tenancy, identity, CRM, sales

```mermaid
erDiagram
    TENANTS ||--o{ MEMBERSHIPS : has
    USERS ||--o{ MEMBERSHIPS : has
    TENANTS ||--o{ INVITATIONS : sends
    TENANTS }o--|| PLANS : on
    TENANTS ||--o{ TENANT_SETTINGS : configures
    TENANTS ||--o{ COMPANIES : owns
    TENANTS ||--o{ CONTACTS : owns
    TENANTS ||--o{ LEADS : owns
    COMPANIES ||--o{ CONTACTS : employs
    LEADS |o--o| CONTACTS : converts_to
    LEADS |o--o| DEALS : converts_to
    CONTACTS ||--o{ DEALS : primary_contact
    COMPANIES ||--o{ DEALS : account
    PIPELINES ||--o{ DEAL_STAGES : has
    DEAL_STAGES ||--o{ DEALS : holds
    DEALS ||--o{ DEAL_PRODUCTS : lists
    PRODUCTS ||--o{ DEAL_PRODUCTS : priced
    USERS ||--o{ DEALS : owns
    USERS ||--o{ SALES_TARGETS : has
    CONTACTS ||--o{ ACTIVITIES : timeline
    CONTACTS ||--o{ TASKS : about
    CONTACTS ||--o{ DOCUMENTS : attached
    CONTACTS ||--o{ CONTACT_FOLLOWERS : followed
    TAGS ||--o{ TAGGABLES : applied
    CUSTOM_FIELD_DEFINITIONS ||--o{ CUSTOM_FIELD_VALUES : defines
    SEGMENTS }o--|| TENANTS : saved
    SAVED_VIEWS }o--|| USERS : owns
    EXTERNAL_IDS }o--|| TENANTS : maps

    TENANTS { string name string gstin string state_code int fy_start_month string status }
    USERS { string email string password_hash bool totp_enabled }
    MEMBERSHIPS { bigint user_id bigint tenant_id string role }
    LEADS { string status string source json utm int score string band bigint owner_id }
    CONTACTS { string first_name string last_name string email string phone_e164 string lifecycle_stage int lock_version }
    COMPANIES { string name string gstin json billing_address string state_code }
    DEALS { bigint stage_id decimal value decimal position date close_date string priority int lock_version }
    DEAL_STAGES { string name string kind decimal probability int sort int rotting_days }
    ACTIVITIES { string type string subject_type bigint subject_id json metadata datetime occurred_at }
```

### 8.2 Finance

```mermaid
erDiagram
    TENANTS ||--o{ INVOICE_SERIES : numbers
    INVOICE_SERIES ||--o{ INVOICES : issues
    DEALS |o--o{ INVOICES : billed_by
    QUOTATIONS |o--o| INVOICES : converts_to
    QUOTATIONS ||--o{ QUOTATION_ITEMS : lists
    INVOICES ||--o{ INVOICE_ITEMS : lists
    PRODUCTS ||--o{ INVOICE_ITEMS : sold
    PAYMENTS ||--o{ PAYMENT_ALLOCATIONS : split
    INVOICES ||--o{ PAYMENT_ALLOCATIONS : settled_by
    PAYMENTS ||--o| TDS_ENTRIES : withholds
    INVOICES ||--o{ CREDIT_NOTES : corrected_by
    INVOICES ||--o{ DEBIT_NOTES : adjusted_by
    VENDORS ||--o{ BILLS : sends
    VENDORS ||--o{ EXPENSES : paid_to

    INVOICE_SERIES { string prefix string fy int next_number }
    INVOICES { string number string status date invoice_date date due_date string place_of_supply decimal taxable decimal cgst decimal sgst decimal igst decimal round_off decimal total }
    INVOICE_ITEMS { string hsn_sac decimal qty decimal rate decimal discount_pct decimal gst_rate decimal taxable_value }
    PAYMENTS { string method string gateway string gateway_payment_id decimal amount date paid_on }
    PAYMENT_ALLOCATIONS { decimal amount }
    PRODUCTS { string name string type string hsn_sac string unit decimal rate decimal gst_rate }
```

### 8.3 Integrations, automation, communication, events

```mermaid
erDiagram
    TENANTS ||--o{ INTEGRATIONS : connects
    INTEGRATIONS ||--o{ WEBHOOK_ENDPOINTS : receives_on
    WEBHOOK_ENDPOINTS ||--o{ WEBHOOK_EVENTS : stores
    INTEGRATIONS ||--o{ INTEGRATION_LOGS : logs
    AUTOMATIONS ||--o{ AUTOMATION_VERSIONS : versions
    AUTOMATION_VERSIONS ||--o{ AUTOMATION_RUNS : executes
    AUTOMATION_RUNS ||--o{ AUTOMATION_RUN_STEPS : steps
    AUTOMATION_RUNS ||--o{ AUTOMATION_APPROVALS : waits_on
    CONTACTS ||--o{ CONVERSATIONS : talks_in
    CONVERSATIONS ||--o{ MESSAGES : contains
    CONTACTS ||--o{ CONSENTS : grants
    MESSAGE_TEMPLATES ||--o{ MESSAGES : renders
    EVENTS ||--o{ EVENT_REGISTRATIONS : registers
    CONTACTS ||--o{ EVENT_REGISTRATIONS : attends
    EVENTS ||--o{ EVENT_RECORDINGS : records

    INTEGRATIONS { string provider string status text credentials_encrypted datetime last_success_at }
    WEBHOOK_EVENTS { string provider string external_event_id bool signature_valid string status int attempts }
    AUTOMATION_VERSIONS { json graph datetime published_at }
    AUTOMATION_RUNS { string trigger_event_id string status int depth }
    MESSAGES { string channel string direction string provider_message_id string status }
    CONSENTS { string channel string purpose string status json evidence }
    EVENTS { string type datetime starts_at string zoom_webinar_id int capacity decimal price }
    EVENT_REGISTRATIONS { string zoom_registrant_id string join_url bool attended int minutes_attended }
```

---

## 9. Proposed API endpoint list (`/api/v1`)

All endpoints are tenant-scoped through the session (SPA) or token (public API). Records in another tenant return 404. Full request and response schemas will be generated as OpenAPI 3.1 into `docs/API.md` (Scramble, D-010).

**Auth and session (P2):** `GET /sanctum/csrf-cookie` · `POST /auth/login` · `POST /auth/logout` · `POST /auth/otp/request` · `POST /auth/otp/verify` · `GET /auth/google/redirect` · `GET /auth/google/callback` · `POST /auth/password/forgot` · `POST /auth/password/reset` · `POST /auth/2fa/enable` · `POST /auth/2fa/confirm` · `POST /auth/2fa/challenge` · `GET /me` · `PATCH /me` · `GET /me/sessions` · `DELETE /me/sessions/{id}` · `POST /me/switch-tenant`

**Tenancy (P2):** `GET|PATCH /tenant` · `GET|PATCH /tenant/settings` · `GET /tenant/usage` · `GET|POST /users` · `PATCH|DELETE /users/{id}` · `GET|POST /invitations` · `DELETE /invitations/{id}` · `POST /invitations/{token}/accept` · `GET /roles` · `GET /permissions` · `GET|POST /api-tokens` · `DELETE /api-tokens/{id}`

**CRM (P3):** `GET|POST /leads` · `GET|PATCH|DELETE /leads/{id}` · `POST /leads/{id}/convert` · `POST /leads/bulk-update` · `GET|POST /contacts` · `GET /contacts/counts` · `GET|PATCH|DELETE /contacts/{id}` · `POST /contacts/bulk-update` · `POST /contacts/bulk-restore` · `POST /contacts/bulk-delete` · `POST /contacts/bulk-restore-deleted` · `POST /contacts/{id}/merge` · `GET /contacts/{id}/duplicates` · `GET /contacts/{id}/timeline` · `POST /contacts/{id}/activities` · `GET /contacts/{id}/documents` · `POST /contacts/{id}/documents/presign` · `POST /contacts/{id}/documents` · `GET /documents/{id}/download` (signed URL) · `DELETE /documents/{id}` · `POST /contacts/{id}/ai-summary` · `GET /contacts/{id}/export` + `DELETE /contacts/{id}/personal-data` (DPDP) · `GET|POST /companies` · `GET|PATCH|DELETE /companies/{id}` · `GET|POST /tasks` · `PATCH|DELETE /tasks/{id}` · `GET|POST /tags` · `GET|POST /segments` · `GET|PATCH|DELETE /segments/{id}` · `GET|POST /saved-views` · `PATCH|DELETE /saved-views/{id}` · `GET|POST /custom-fields` · `PATCH|DELETE /custom-fields/{id}` · `GET|POST|PATCH /assignment-rules` · `GET|POST|PATCH /scoring-rules` · `POST /imports` · `GET /imports/{id}` · `POST /imports/{id}/mapping` · `GET /imports/{id}/preview` · `POST /imports/{id}/start` · `GET /imports/{id}/report` · `POST /exports` · `GET /exports/{id}` · `GET /search` · `GET /notifications` · `POST /notifications/read` · `GET /dashboard`

**Sales (P3):** `GET|POST /pipelines` · `PATCH|DELETE /pipelines/{id}` · `GET|POST /pipelines/{id}/stages` · `PATCH|DELETE /deal-stages/{id}` · `POST /deal-stages/reorder` · `GET|POST /deals` · `GET|PATCH|DELETE /deals/{id}` · `POST /deals/{id}/move` · `GET|POST /deals/{id}/products` · `PATCH|DELETE /deal-products/{id}` · `GET /forecast` · `GET|POST /sales-targets` · `GET|POST /lost-reasons`

**Finance (P4):** `GET|POST /products` · `PATCH|DELETE /products/{id}` · `GET|POST /quotations` · `GET|PATCH /quotations/{id}` · `POST /quotations/{id}/versions` · `POST /quotations/{id}/send` · `GET /public/quotations/{token}` + `POST /public/quotations/{token}/accept` · `GET|POST /invoices` · `GET|PATCH /invoices/{id}` (draft only) · `POST /invoices/from-deal/{dealId}` · `POST /invoices/{id}/request-approval` · `POST /invoices/{id}/approve` · `POST /invoices/{id}/reject` · `POST /invoices/{id}/issue` · `GET /invoices/{id}/pdf` · `POST /invoices/{id}/send` · `POST /invoices/{id}/reminders` · `POST /invoices/{id}/duplicate` · `POST /invoices/{id}/cancel` · `GET|POST /credit-notes` · `GET|POST /debit-notes` · `GET|POST /invoice-series` · `PATCH /invoice-series/{id}` · `GET|POST /payments` · `GET /payments/{id}` · `POST /payments/{id}/allocations` · `GET|POST /expenses` · `PATCH|DELETE /expenses/{id}` · `GET|POST /vendors` · `GET|POST /bills` · `GET /finance/summary` · `GET /reports/tds`

**Integrations (P5+):** `GET /integrations` · `GET|PUT /integrations/{provider}` · `POST /integrations/{provider}/connect` · `GET /integrations/{provider}/oauth/callback` · `POST /integrations/{provider}/disconnect` · `POST /integrations/{provider}/test` · `GET /integrations/{provider}/logs` · `POST /invoices/{id}/payment-link` · webhooks (unauthenticated, signature-verified, tenant from path token): `POST /webhooks/razorpay/{token}` · `POST /webhooks/whatsapp-cloud/{token}` (+ `GET` verify) · `POST /webhooks/wati/{token}` · `POST /webhooks/meta-leads/{token}` (+ `GET` verify) · `POST /webhooks/zoom/{token}` · `POST /webhooks/ses/{token}` · `POST /webhooks/inbound/{token}` (automation trigger) · `GET|POST /webhook-subscriptions` (outgoing, for n8n) · `DELETE /webhook-subscriptions/{id}`

**Automation (P6):** `GET|POST /automations` · `GET|PATCH|DELETE /automations/{id}` · `POST /automations/{id}/versions` · `POST /automation-versions/{id}/publish` · `POST /automations/{id}/pause` · `POST /automations/{id}/resume` · `POST /automations/{id}/test` · `GET /automations/{id}/runs` · `GET /automation-runs/{id}` · `POST /automation-runs/{id}/retry` · `POST /automation-runs/{id}/cancel` · `GET /automation-approvals` · `POST /automation-approvals/{id}/approve|reject` · `GET /automation-templates`

**Communication (P7):** `GET /conversations` · `GET|PATCH /conversations/{id}` · `GET|POST /conversations/{id}/messages` · `POST /conversations/{id}/notes` · `GET /message-templates` · `POST /message-templates/sync` · `GET|POST /email-templates` · `GET|POST /contacts/{id}/consents` · `GET /public/unsubscribe/{token}`

**Events (P8):** `GET|POST /events` · `GET|PATCH|DELETE /events/{id}` · `GET|POST /events/{id}/registrations` · `GET /events/{id}/recordings` · `GET /public/events/{slug}` · `POST /public/events/{slug}/register`

**Reporting & AI (P9):** `GET /reports/standard/{key}` · `GET|POST /reports` · `GET|PATCH|DELETE /reports/{id}` · `POST /reports/{id}/run` · `GET|POST /reports/{id}/schedules` · `POST /ai/reply-draft` · `POST /ai/call-summary` · `GET /ai/next-best-action/{subject}`

**Platform:** `GET /health` (liveness) · `GET /health/ready` (DB, Redis, queue, storage) · Filament `/admin` (super-admin only, separate guard)

---

## 10. Phase 1 preview (for context; not started)

1. `git mv` the current app into `/web`, update `netlify.toml` (`base = "web"`), and verify the Netlify build and the QA matrix are unchanged.
2. `/api`: Laravel 12 skeleton with the module layout, Pest, Larastan 8, Pint, Sentry, `GET /health`.
3. `/infra/docker-compose.yml`: php-fpm, nginx, mysql 8.4, redis 7, horizon, scheduler, mailpit, minio, n8n, chromium-pdf worker.
4. GitHub Actions: web (lint, typecheck, Vitest, Playwright mock-mode QA) + api (Pint, Larastan, Pest, composer audit) + secrets scan.
5. `.env.example` files, `docs/RUNBOOK.md` (local setup), `docs/API.md` stub.

---

## 11. What the owner needs to decide or provide

**Decisions now (blocking Phase 1–3 design):**

1. Approve or reject each gap marked **needs approval** in §6 (G-1 to G-7), and choose an option for G-9 (tickets).
2. Branching: there is no `main`. Should a `main` branch be created from the current default branch, with phase PRs targeting it? Until you decide, phase branches target `claude/beautiful-carson-akla0n`.
3. Product domain for SaaS (R-1): e.g. `nexora.in`. Required before live mode.

**Paid services (rule 6; needed by the phase shown, not now):**

| Service                                                     | Needed by                         | Purpose                                    |
| ----------------------------------------------------------- | --------------------------------- | ------------------------------------------ |
| Domain + DNS                                                | P3 (live mode)                    | `app.` / `api.` subdomains for cookie auth |
| Backend hosting (VPS on AWS Mumbai, Forge or Laravel Cloud) | P3 staging                        | API, workers, scheduler                    |
| Managed MySQL 8.4 (Mumbai) with PITR                        | P3 staging                        | Database                                   |
| Managed Redis                                               | P3 staging                        | Queues, cache                              |
| S3 bucket (ap-south-1)                                      | P3                                | Documents, PDFs, exports                   |
| Sentry                                                      | P1 (free tier is enough to start) | Error tracking                             |
| Amazon SES (Mumbai)                                         | P7                                | Transactional and marketing email          |
| Razorpay account (test mode is free)                        | P5                                | Payments                                   |
| Meta Business + WhatsApp Cloud API or WATI                  | P7                                | WhatsApp, lead ads                         |
| Zoom Pro + Webinar add-on (test account)                    | P8                                | Webinars                                   |
| AI provider key                                             | P9                                | Summaries, drafts                          |
