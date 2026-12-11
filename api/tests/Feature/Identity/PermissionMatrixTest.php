<?php

declare(strict_types=1);

use App\Modules\Identity\Support\Roles;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/*
| Role × action proof (D-038): every protected endpoint is called by every role, and the answer
| must match config/permissions.php. When a module adds endpoints, it adds rows here.
*/

/** @return array<string, array{0: string, 1: string, 2: string, 3?: array<string, mixed>}> permission, method, url, body */
function protectedEndpoints(): array
{
    return [
        'list members' => ['users.view', 'GET', '/api/v1/users'],
        'list roles' => ['users.view', 'GET', '/api/v1/roles'],
        'list permissions' => ['users.view', 'GET', '/api/v1/permissions'],
        'list teams' => ['users.view', 'GET', '/api/v1/teams'],
        'list invitations' => ['users.manage', 'GET', '/api/v1/invitations'],
        'invite' => ['users.manage', 'POST', '/api/v1/invitations', ['email' => 'new@example.in', 'role' => 'Read-only']],
        'create team' => ['teams.manage', 'POST', '/api/v1/teams', ['name' => 'East']],
        'company settings' => ['tenant.view', 'GET', '/api/v1/tenant'],
        'plan usage' => ['tenant.view', 'GET', '/api/v1/tenant/usage'],
        'edit company' => ['tenant.manage', 'PATCH', '/api/v1/tenant', ['name' => 'Renamed', 'lock_version' => 1]],
        'list API tokens' => ['api_tokens.manage', 'GET', '/api/v1/api-tokens'],
        'audit log' => ['audit.view', 'GET', '/api/v1/audit-events'],
    ];
}

it('enforces the matrix for every role and endpoint', function (string $role, string $endpoint) {
    [$permission, $method, $url] = protectedEndpoints()[$endpoint];
    $body = protectedEndpoints()[$endpoint][3] ?? [];
    $tenant = $this->makeTenant();
    $this->makeMember($tenant, 'Owner');
    $this->signIn($this->makeMember($tenant, $role));

    $response = $this->json($method, $url, $body);

    if (app(Roles::class)->roleGrants($role, $permission)) {
        expect($response->status())->toBeLessThan(300, "{$role} should be allowed to {$endpoint}: ".$response->getContent());
    } else {
        assertProblem($response, 403, 'auth.forbidden');
    }
})->with(['Owner', 'Admin', 'Sales manager', 'Sales rep', 'Accountant', 'Support', 'Read-only'])->with(array_keys(protectedEndpoints()));

it('keeps every role inside the catalog, with Owner holding everything', function () {
    $roles = app(Roles::class);
    foreach ($roles->definitions() as $name => $definition) {
        expect(array_diff($definition['permissions'], $roles->catalog()))->toBe([], "{$name} has unknown permissions")
            ->and($definition['permissions'])->toBe(array_values(array_unique($definition['permissions'])))
            ->and($definition['visibility'])->toBeIn(['own', 'team', 'all']);
    }
    expect($roles->permissionsOf('Owner'))->toEqualCanonicalizing($roles->catalog())
        ->and(collect($roles->permissionsOf('Read-only'))->every(fn ($p) => str_ends_with($p, '.view')))->toBeTrue()
        ->and($roles->names())->toBe(['Owner', 'Admin', 'Sales manager', 'Sales rep', 'Accountant', 'Support', 'Read-only']);
});

it('mirrors the matrix in the database after seeding', function () {
    foreach (app(Roles::class)->definitions() as $name => $definition) {
        $stored = DB::table('role_has_permissions')
            ->join('roles', 'roles.id', '=', 'role_has_permissions.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('roles.name', $name)->whereNull('roles.tenant_id')
            ->pluck('permissions.name')->all();
        expect($stored)->toEqualCanonicalizing($definition['permissions']);
    }
});

it('has an up-to-date docs/PERMISSIONS.md', function () {
    expect(Artisan::call('nexora:permissions:doc', ['--check' => true]))->toBe(0, 'Run php artisan nexora:permissions:doc');
});
