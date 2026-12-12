# Feature: CRM and sales on live data (Phase 3)

## Scope

Leads, contacts, companies, deals and pipelines; the timeline, tasks, tickets, notifications
and @mentions; documents; assignment rules, lead scoring, duplicates and merge; imports,
exports and bulk changes with undo; search and the dashboard. The existing Dashboard,
Contacts, Contact detail, Companies, Pipeline and Tasks screens now run on the live API with
the same design and behaviour (spec §7). Hosting: localhost (D-057).

## Acceptance criteria

| # | Criterion | How it is proven | Result |
| --- | --- | --- | --- |
| 1 | CRM and sales endpoints: success, validation error, permission denial and cross-tenant 404 for each | `tests/Feature/Crm/*` (76 tests); `PermissionDenialTest` and `TenantIsolationTest` walk every route, so new routes are covered automatically | Pass |
| 2 | Visibility own / team / all per role, on lists, details, search, counts and the dashboard | `ContactsCompaniesTest` (rep sees own), `LeadsTest`, `SettingsDashboardTest`, `SearchTest` | Pass |
| 3 | Leads: create with duplicate check (409 with the matches), convert to contact + company + deal, merge | `LeadsTest` | Pass |
| 4 | Assignment rules (round-robin, least load, named user; IST hours; reassign if not contacted) and scoring rules | `LeadsTest`, `MaintenanceTest` | Pass |
| 5 | Pipelines with configurable stages; Kanban moves with neighbour ids and fractional positions; required fields per stage; won/lost | `PipelinesDealsTest`; live run moves a deal and it stays after reload | Pass |
| 6 | Timeline, tasks, tickets (SLA due times), notifications, @mentions | `TimelineTasksTicketsTest` | Pass |
| 7 | Files: presigned upload, type and size checks, virus scan or a clear refusal, 10-minute downloads | `FilesDataTransferTest`; live run uploads a PDF to MinIO | Pass |
| 8 | Import: upload → mapping → preview of the first 20 rows → queued run → report → 24 h undo; ≤ 50k rows; plan contact limit | `FilesDataTransferTest`; live run imports 34 rows with 1 reported problem | Pass |
| 9 | Export: queued, formula-safe, emailed link valid 24 h | `FilesDataTransferTest`; live run queues an export | Pass |
| 10 | Bulk actions with Undo (inline ≤ 500, queued above) | `FilesDataTransferTest`; live run changes status of selected contacts and undoes it | Pass |
| 11 | Inline edit with `lock_version` (409 `record.stale` on a stale save) | `LeadsTest`, `PipelinesDealsTest`, `SettingsDashboardTest`; `web/lib/live/http.test.ts` | Pass |
| 12 | Search across leads, contacts, companies and deals, ≥ 2 characters | `SearchTest`; live run finds the contact and the deal | Pass |
| 13 | p95 < 300 ms for lists and details at 100k contacts; dashboard < 500 ms | `scripts/perf/crm-load.php` (table below) | Pass |
| 14 | Screens unchanged in design; server paging, sorting and filters on Contacts and Companies (D-023) | QA matrix 80/80 in sample mode; live screenshots below | Pass |
| 15 | Accessibility: zero axe violations | axe (WCAG 2.1 AA) on every live screen at 1440 and 390, and the QA matrix | Pass |
| 16 | No simulated behaviour in runtime code | `scripts/ci/check-no-simulation.sh` | Pass |

Totals: API 379 tests (6,923 assertions), Larastan level 8 clean, Pint clean; web unit tests
31, type check and lint clean.

## Performance at 100k contacts

`php scripts/perf/crm-load.php measure 15`: in-process timings on the local MySQL 8.4
(128 MB buffer pool), one business with 100,000 contacts, 10,000 companies and their deals and
activities.

| Endpoint | p50 ms | p95 ms | Target |
| --- | --- | --- | --- |
| contacts list | 14 | 16 | 300 |
| contacts list, page 200 | 20 | 22 | 300 |
| contacts filtered + sorted | 34 | 39 | 300 |
| contacts search "sharma" | 178 | 207 | 300 |
| contacts list (rep, own) | 22 | 24 | 300 |
| contact detail | 18 | 21 | 300 |
| contact timeline (busy) | 15 | 20 | 300 |
| contacts sorted by company | 162 | 213 | 300 |
| contacts sorted by owner | 27 | 29 | 300 |
| contacts facets | 61 | 69 | 300 |
| companies list (with figures) | 35 | 42 | 300 |
| companies by pipeline value | 63 | 86 | 300 |
| companies by contacts | 142 | 171 | 300 |
| leads list | 34 | 42 | 300 |
| deals board | 90 | 103 | 300 |
| deals list | 44 | 71 | 300 |
| deal detail | 10 | 13 | 300 |
| global search | 113 | 120 | 300 |
| activity feed | 8 | 10 | 300 |
| dashboard | 27 | 30 | 500 |

The first run missed the target on three new endpoints: sort by company 683 ms, sort by owner
599 ms, facets 404 ms. They were fixed with covering indexes and group-window paging (D-094,
D-104).

## Live end-to-end run (localhost)

API on `localhost:8000` with queue workers, MinIO for files, the web app built with
`NEXT_PUBLIC_DATA_MODE=live`, Chromium driven by Playwright. Request counts are per step.

1. Sign up "Rao Traders" and set up two-factor (5 requests)
2. Upload a 35-row CSV; it is scanned and read; mapping suggested from the headers (21)
3. Preview, then import: 34 added, 1 problem row in the report (19)
4. Server paging 1–25 → 26–34 of 34 (1); sort by company on the server (1)
5. Search and the "Hot" view filter on the server (8)
6. Bulk status change on selected contacts, then Undo on the server (17)
7. Export queued, with the "we'll email you a link" message (1)
8. New contact with the company chosen by searching in the picker (7)
9. Note logged and a PDF uploaded to storage (13)
10. Deal created and moved to Proposal; still there after reload (19)
11. Task created; it shows in the list and the sidebar badge (8)
12. Global search finds the contact and the deal (13)
13. Dashboard, Contacts, Contact detail, Companies, Pipeline and Tasks at 390 px

No console errors, no CSP violations, no 429 responses, 0 axe violations.

## Screenshots (live data)

| Screen | 1440 | 390 |
| --- | --- | --- |
| Dashboard | ![](../phase-3/dashboard-1440.png) | ![](../phase-3/dashboard-390.png) |
| Contacts | ![](../phase-3/contacts-1440.png) | ![](../phase-3/contacts-390.png) |
| Contact detail | ![](../phase-3/contact-detail-1440.png) | ![](../phase-3/contact-detail-390.png) |
| Companies | ![](../phase-3/companies-1440.png) | ![](../phase-3/companies-390.png) |
| Pipeline | ![](../phase-3/pipeline-1440.png) | ![](../phase-3/pipeline-390.png) |
| Tasks | ![](../phase-3/tasks-1440.png) | ![](../phase-3/tasks-390.png) |

Import wizard: [mapping](../phase-3/import-map.png), [preview](../phase-3/import-preview.png),
[done](../phase-3/import-done.png). Also: [after a bulk change](../phase-3/bulk-after.png),
[search](../phase-3/search-1440.png), [empty contacts](../phase-3/contacts-empty.png),
[empty dashboard](../phase-3/dashboard-empty.png).

## Known limits

- The front end has no screens yet for leads, tickets, pipelines and stages, assignment and
  scoring rules, custom fields or targets. The API is complete and tested; the screens are
  proposed in the Phase 3 report and need owner approval because they are new pages.
- The Pipeline board shows the six standard stages (D-097).
- Segments: tables only; the API and screens move to Phase 6 (D-079).
- Finance figures on the dashboard are ₹0 until Phase 4 (D-076).
- Search uses MySQL FULLTEXT; past about a million records per business it should move to a
  search engine (D-073).
- Found while testing, not changed: in the frozen component library, menus and selects inside
  a dialog open underneath it (`z-dropdown` 50 under `z-modal` 70), so mouse clicks can't
  reach their options; the keyboard works. It predates the backend and affects the demo site
  too. The fix is one class in `web/components/ui/popover.tsx` and needs owner approval.
