# Modules

NEXORA's API is a modular monolith. Each folder here is one bounded context with its own
service provider, routes (`routes/api.php`, mounted under `/api/v1`), migrations
(`Database/Migrations`), models, actions, policies, jobs and events.

| Module | Owns | Phase |
| --- | --- | --- |
| Tenancy | tenants, plans, limits, usage, tenant settings | 2 |
| Identity | users, memberships, roles and permissions, sessions, API tokens | 2 |
| Crm | leads, contacts, companies, activities, tasks, tickets, files, imports, segments | 3 |
| Sales | pipelines, stages, deals, products, quotations, forecast | 3–4 |
| Finance | invoices, series, payments, credit/debit notes, expenses, ledger | 4 |
| Integrations | adapters, credentials, webhooks, provider logs | 5 |
| Automation | automations, versions, runs, approvals | 6 |
| Communication | inbox, messages, templates, consents | 7 |
| Events | events, registrations, Zoom webinars | 8 |
| Reporting | reports, schedules, AI features | 9 |
| Billing | NEXORA's own subscription billing of tenants | 10 |

Rules (enforced in `tests/Arch`):

- Code in a module may use another module only through its `Actions`, `Events` and `Contracts`.
- Every class declares `strict_types`.
- No debugging helpers (`dd`, `dump`, `ray`) in application code.
