# Permissions

Generated from `api/config/permissions.php` by `php artisan nexora:permissions:doc`. Do not edit by hand.

Effective access = the role's permissions in the current business ∩ the API token's abilities (for token requests). Records a role sees in lists are limited by its visibility: **own** (records they own), **team** (their team's) or **all**.

## Roles

| Role | Visibility | Two-factor | Permissions | Description |
|---|---|---|---|---|
| Owner | all | required | 87 | Full control of the business account, including billing. |
| Admin | all | required | 85 | Manages users, settings and all data. Cannot change billing or create other admins. |
| Sales manager | team | optional | 64 | Runs the sales team: all CRM and deal data, approvals, reports. |
| Sales rep | own | optional | 39 | Works their own leads, contacts and deals. |
| Accountant | all | optional | 31 | Invoices, payments, expenses and finance reports. |
| Support | all | optional | 20 | Handles tickets and conversations for all customers. |
| Read-only | all | optional | 20 | Sees everything, changes nothing. |

## Matrix

✓ = granted.

### Leads

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `leads.view` | ✓ | ✓ | ✓ | ✓ |  | ✓ | ✓ |
| `leads.create` | ✓ | ✓ | ✓ | ✓ |  |  |  |
| `leads.update` | ✓ | ✓ | ✓ | ✓ |  |  |  |
| `leads.delete` | ✓ | ✓ | ✓ |  |  |  |  |
| `leads.import` | ✓ | ✓ | ✓ |  |  |  |  |
| `leads.export` | ✓ | ✓ | ✓ |  |  |  |  |
| `leads.convert` | ✓ | ✓ | ✓ | ✓ |  |  |  |

### Contacts

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `contacts.view` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `contacts.create` | ✓ | ✓ | ✓ | ✓ |  |  |  |
| `contacts.update` | ✓ | ✓ | ✓ | ✓ |  | ✓ |  |
| `contacts.delete` | ✓ | ✓ | ✓ |  |  |  |  |
| `contacts.import` | ✓ | ✓ | ✓ |  |  |  |  |
| `contacts.export` | ✓ | ✓ | ✓ |  |  |  |  |
| `contacts.merge` | ✓ | ✓ | ✓ | ✓ |  |  |  |

### Companies

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `companies.view` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `companies.create` | ✓ | ✓ | ✓ | ✓ |  |  |  |
| `companies.update` | ✓ | ✓ | ✓ | ✓ |  |  |  |
| `companies.delete` | ✓ | ✓ | ✓ |  |  |  |  |

### Activities

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `activities.view` | ✓ | ✓ | ✓ | ✓ |  | ✓ | ✓ |
| `activities.create` | ✓ | ✓ | ✓ | ✓ |  | ✓ |  |
| `activities.update` | ✓ | ✓ | ✓ | ✓ |  |  |  |
| `activities.delete` | ✓ | ✓ | ✓ |  |  |  |  |

### Tasks

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `tasks.view` | ✓ | ✓ | ✓ | ✓ |  | ✓ | ✓ |
| `tasks.create` | ✓ | ✓ | ✓ | ✓ |  | ✓ |  |
| `tasks.update` | ✓ | ✓ | ✓ | ✓ |  | ✓ |  |
| `tasks.delete` | ✓ | ✓ | ✓ |  |  |  |  |

### Tickets

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `tickets.view` | ✓ | ✓ | ✓ | ✓ |  | ✓ | ✓ |
| `tickets.create` | ✓ | ✓ | ✓ | ✓ |  | ✓ |  |
| `tickets.update` | ✓ | ✓ | ✓ |  |  | ✓ |  |
| `tickets.delete` | ✓ | ✓ | ✓ |  |  | ✓ |  |

### Deals

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `deals.view` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `deals.create` | ✓ | ✓ | ✓ | ✓ |  |  |  |
| `deals.update` | ✓ | ✓ | ✓ | ✓ |  |  |  |
| `deals.delete` | ✓ | ✓ | ✓ |  |  |  |  |
| `deals.export` | ✓ | ✓ | ✓ |  |  |  |  |

### Products

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `products.view` | ✓ | ✓ | ✓ | ✓ | ✓ |  | ✓ |
| `products.create` | ✓ | ✓ |  |  | ✓ |  |  |
| `products.update` | ✓ | ✓ |  |  | ✓ |  |  |
| `products.delete` | ✓ | ✓ |  |  | ✓ |  |  |

### Quotations

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `quotations.view` | ✓ | ✓ | ✓ | ✓ | ✓ |  | ✓ |
| `quotations.create` | ✓ | ✓ | ✓ | ✓ |  |  |  |
| `quotations.update` | ✓ | ✓ | ✓ | ✓ |  |  |  |
| `quotations.delete` | ✓ | ✓ | ✓ |  |  |  |  |

### Pipelines

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `pipelines.manage` | ✓ | ✓ | ✓ |  |  |  |  |

### Crm

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `crm.configure` | ✓ | ✓ | ✓ |  |  |  |  |

### Invoices

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `invoices.view` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `invoices.create` | ✓ | ✓ | ✓ | ✓ | ✓ |  |  |
| `invoices.update` | ✓ | ✓ | ✓ | ✓ | ✓ |  |  |
| `invoices.delete` | ✓ | ✓ |  |  | ✓ |  |  |
| `invoices.approve` | ✓ | ✓ | ✓ |  | ✓ |  |  |
| `invoices.issue` | ✓ | ✓ |  |  | ✓ |  |  |
| `invoices.send` | ✓ | ✓ | ✓ | ✓ | ✓ |  |  |
| `invoices.cancel` | ✓ | ✓ |  |  | ✓ |  |  |
| `invoices.export` | ✓ | ✓ |  |  | ✓ |  |  |

### Payments

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `payments.view` | ✓ | ✓ | ✓ | ✓ | ✓ |  | ✓ |
| `payments.create` | ✓ | ✓ |  |  | ✓ |  |  |
| `payments.update` | ✓ | ✓ |  |  | ✓ |  |  |
| `payments.delete` | ✓ | ✓ |  |  | ✓ |  |  |

### Expenses

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `expenses.view` | ✓ | ✓ |  |  | ✓ |  | ✓ |
| `expenses.create` | ✓ | ✓ |  |  | ✓ |  |  |
| `expenses.update` | ✓ | ✓ |  |  | ✓ |  |  |
| `expenses.delete` | ✓ | ✓ |  |  | ✓ |  |  |

### Credit notes

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `credit_notes.create` | ✓ | ✓ |  |  | ✓ |  |  |

### Finance

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `finance.reports` | ✓ | ✓ |  |  | ✓ |  |  |

### Inbox

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `inbox.view` | ✓ | ✓ | ✓ | ✓ |  | ✓ | ✓ |
| `inbox.reply` | ✓ | ✓ | ✓ | ✓ |  | ✓ |  |

### Campaigns

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `campaigns.manage` | ✓ | ✓ | ✓ |  |  |  |  |

### Templates

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `templates.manage` | ✓ | ✓ | ✓ |  |  |  |  |

### Events

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `events.view` | ✓ | ✓ | ✓ | ✓ |  |  | ✓ |
| `events.manage` | ✓ | ✓ | ✓ |  |  |  |  |

### Automations

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `automations.view` | ✓ | ✓ | ✓ | ✓ |  |  | ✓ |
| `automations.manage` | ✓ | ✓ | ✓ |  |  |  |  |
| `automations.approve` | ✓ | ✓ | ✓ |  |  |  |  |

### Reports

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `reports.view` | ✓ | ✓ | ✓ | ✓ | ✓ |  | ✓ |
| `reports.manage` | ✓ | ✓ | ✓ |  |  |  |  |

### Ai

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `ai.use` | ✓ | ✓ | ✓ | ✓ |  | ✓ |  |

### Integrations

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `integrations.view` | ✓ | ✓ | ✓ |  |  |  | ✓ |
| `integrations.manage` | ✓ | ✓ |  |  |  |  |  |

### Users

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `users.view` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `users.manage` | ✓ | ✓ |  |  |  |  |  |

### Roles

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `roles.assign_admin` | ✓ |  |  |  |  |  |  |

### Teams

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `teams.manage` | ✓ | ✓ | ✓ |  |  |  |  |

### Tenant

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `tenant.view` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `tenant.manage` | ✓ | ✓ |  |  |  |  |  |

### Billing

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `billing.manage` | ✓ |  |  |  |  |  |  |

### Audit

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `audit.view` | ✓ | ✓ |  |  | ✓ |  | ✓ |

### Api tokens

| Permission | Owner | Admin | Sales mgr | Sales rep | Accountant | Support | Read-only |
|---|---|---|---|---|---|---|---|
| `api_tokens.manage` | ✓ | ✓ |  |  |  |  |  |
