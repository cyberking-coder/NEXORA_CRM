<?php

declare(strict_types=1);

/*
| Permission catalog and the seven system roles (D-038). This file is the single source of
| truth: it seeds spatie/laravel-permission, drives policy tests (every role × action) and
| generates docs/PERMISSIONS.md (`php artisan nexora:permissions-doc`).
|
| visibility: which records a role sees in lists by default.
|   own  = records they own · team = their team's records · all = every record in the tenant
*/

$crm = ['leads', 'contacts', 'companies', 'activities', 'tasks', 'tickets'];
$all = static fn (array $resources, array $actions) => array_merge(...array_map(
    static fn (string $r) => array_map(static fn (string $a) => "{$r}.{$a}", $actions),
    $resources,
));

$catalog = array_merge(
    $all($crm, ['view', 'create', 'update', 'delete']),
    ['contacts.import', 'contacts.export', 'contacts.merge', 'leads.import', 'leads.export', 'leads.convert'],
    $all(['deals', 'products', 'quotations'], ['view', 'create', 'update', 'delete']),
    ['deals.export', 'pipelines.manage', 'crm.configure'],
    $all(['invoices'], ['view', 'create', 'update', 'delete', 'approve', 'issue', 'send', 'cancel', 'export']),
    $all(['payments', 'expenses'], ['view', 'create', 'update', 'delete']),
    ['credit_notes.create', 'finance.reports'],
    ['inbox.view', 'inbox.reply', 'campaigns.manage', 'templates.manage'],
    ['events.view', 'events.manage'],
    ['automations.view', 'automations.manage', 'automations.approve'],
    ['reports.view', 'reports.manage', 'ai.use'],
    ['integrations.view', 'integrations.manage'],
    ['users.view', 'users.manage', 'roles.assign_admin', 'teams.manage'],
    ['tenant.view', 'tenant.manage', 'billing.manage', 'audit.view', 'api_tokens.manage'],
);

$except = static fn (array $remove) => array_values(array_diff($catalog, $remove));
$only = static fn (array $prefixes, array $extra = []) => array_values(array_unique(array_merge(
    array_filter($catalog, static function (string $p) use ($prefixes) {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($p, $prefix)) {
                return true;
            }
        }

        return false;
    }),
    $extra,
)));

$salesRep = array_merge(
    $all(['leads', 'contacts', 'companies', 'activities', 'tasks'], ['view', 'create', 'update']),
    ['tickets.view', 'tickets.create', 'leads.convert', 'contacts.merge'],
    $all(['deals', 'quotations'], ['view', 'create', 'update']),
    ['products.view', 'invoices.view', 'invoices.create', 'invoices.update', 'invoices.send', 'payments.view'],
    ['inbox.view', 'inbox.reply', 'events.view', 'automations.view', 'reports.view', 'ai.use', 'users.view', 'tenant.view'],
);

return [
    'catalog' => $catalog,

    'roles' => [
        'Owner' => [
            'description' => 'Full control of the business account, including billing.',
            'visibility' => 'all',
            'permissions' => $catalog,
        ],
        'Admin' => [
            'description' => 'Manages users, settings and all data. Cannot change billing or create other admins.',
            'visibility' => 'all',
            'permissions' => $except(['billing.manage', 'roles.assign_admin']),
        ],
        'Sales manager' => [
            'description' => 'Runs the sales team: all CRM and deal data, approvals, reports.',
            'visibility' => 'team',
            'permissions' => array_values(array_unique(array_merge(
                $only(['leads.', 'contacts.', 'companies.', 'activities.', 'tasks.', 'tickets.', 'deals.', 'quotations.', 'inbox.', 'events.', 'reports.', 'automations.']),
                ['pipelines.manage', 'crm.configure', 'products.view', 'invoices.view', 'invoices.create', 'invoices.update', 'invoices.send', 'invoices.approve', 'payments.view', 'campaigns.manage', 'templates.manage', 'ai.use', 'users.view', 'teams.manage', 'tenant.view', 'integrations.view'],
            ))),
        ],
        'Sales rep' => [
            'description' => 'Works their own leads, contacts and deals.',
            'visibility' => 'own',
            'permissions' => $salesRep,
        ],
        'Accountant' => [
            'description' => 'Invoices, payments, expenses and finance reports.',
            'visibility' => 'all',
            'permissions' => array_values(array_unique(array_merge(
                $only(['invoices.', 'payments.', 'expenses.', 'products.', 'credit_notes.', 'finance.']),
                ['contacts.view', 'companies.view', 'deals.view', 'quotations.view', 'reports.view', 'users.view', 'tenant.view', 'audit.view'],
            ))),
        ],
        'Support' => [
            'description' => 'Handles tickets and conversations for all customers.',
            'visibility' => 'all',
            'permissions' => array_values(array_unique(array_merge(
                $only(['tickets.', 'inbox.']),
                ['contacts.view', 'contacts.update', 'companies.view', 'activities.view', 'activities.create', 'tasks.view', 'tasks.create', 'tasks.update', 'leads.view', 'deals.view', 'invoices.view', 'ai.use', 'users.view', 'tenant.view'],
            ))),
        ],
        'Read-only' => [
            'description' => 'Sees everything, changes nothing.',
            'visibility' => 'all',
            'permissions' => array_values(array_filter($catalog, static fn (string $p) => str_ends_with($p, '.view'))),
        ],
    ],

    // Roles that must have two-factor authentication before using the app (D-031).
    'two_factor_required' => ['Owner', 'Admin'],

    // Only these roles may grant the Owner or Admin role.
    'privileged_roles' => ['Owner', 'Admin'],
];
