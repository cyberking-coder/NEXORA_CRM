<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Roles and permissions (D-038).
 *
 * config/permissions.php is the source of truth for what each role may do; the seeded
 * role_has_permissions table mirrors it for reporting. A user's role in a tenant is stored by
 * spatie/laravel-permission in model_has_roles with the tenant as the team.
 */
final class Roles
{
    /** @var array<string, string|null> role per "userId:tenantId" for this request */
    private array $memo = [];

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->definitions());
    }

    /** @return list<string> */
    public function catalog(): array
    {
        /** @var list<string> */
        return config('permissions.catalog');
    }

    /** @return array<string, array{description: string, visibility: string, permissions: list<string>}> */
    public function definitions(): array
    {
        /** @var array<string, array{description: string, visibility: string, permissions: list<string>}> */
        return config('permissions.roles');
    }

    public function exists(string $role): bool
    {
        return array_key_exists($role, $this->definitions());
    }

    /** @return list<string> */
    public function permissionsOf(?string $role): array
    {
        return $role === null ? [] : ($this->definitions()[$role]['permissions'] ?? []);
    }

    public function roleGrants(?string $role, string $permission): bool
    {
        return in_array($permission, $this->permissionsOf($role), true);
    }

    public function visibilityOf(?string $role): string
    {
        return $role === null ? 'own' : ($this->definitions()[$role]['visibility'] ?? 'own');
    }

    public function requiresTwoFactor(?string $role): bool
    {
        /** @var list<string> $roles */
        $roles = config('permissions.two_factor_required');

        return $role !== null && in_array($role, $roles, true);
    }

    public function isPrivileged(string $role): bool
    {
        /** @var list<string> $roles */
        $roles = config('permissions.privileged_roles');

        return in_array($role, $roles, true);
    }

    /** The user's role in the current tenant. */
    public function roleOf(User $user): ?string
    {
        $tenantId = app(Tenancy::class)->id();

        return $tenantId === null ? null : $this->roleIn($user, $tenantId);
    }

    public function roleIn(User $user, int $tenantId): ?string
    {
        $key = $user->getKey().':'.$tenantId;
        if (! array_key_exists($key, $this->memo)) {
            $name = DB::table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_has_roles.model_type', $user->getMorphClass())
                ->where('model_has_roles.model_id', $user->getKey())
                ->where('model_has_roles.tenant_id', $tenantId)
                ->value('roles.name');
            $this->memo[$key] = is_string($name) ? $name : null;
        }

        return $this->memo[$key];
    }

    /** Gives the user exactly one role in the tenant. */
    public function assign(User $user, Tenant $tenant, string $role): void
    {
        if (! $this->exists($role)) {
            throw new InvalidArgumentException("Unknown role {$role}.");
        }

        app(Tenancy::class)->run($tenant, function () use ($user, $role): void {
            $user->unsetRelation('roles');
            $user->syncRoles([$role]);
            $user->unsetRelation('roles');
        });
        unset($this->memo[$user->getKey().':'.$tenant->getKey()]);
    }

    public function revoke(User $user, Tenant $tenant): void
    {
        DB::table('model_has_roles')
            ->where('model_type', $user->getMorphClass())
            ->where('model_id', $user->getKey())
            ->where('tenant_id', $tenant->getKey())
            ->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        unset($this->memo[$user->getKey().':'.$tenant->getKey()]);
    }

    /** Creates the system roles and permissions and mirrors the matrix into the database. */
    public function sync(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();
        $previousTeam = getPermissionsTeamId();
        setPermissionsTeamId(null);

        try {
            DB::transaction(function (): void {
                $now = now();
                foreach ($this->catalog() as $name) {
                    DB::table('permissions')->insertOrIgnore(['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
                }
                DB::table('permissions')->whereNotIn('name', $this->catalog())->delete();

                foreach ($this->definitions() as $name => $definition) {
                    $role = Role::query()->whereNull('tenant_id')->where('name', $name)->where('guard_name', 'web')->first()
                        ?? Role::query()->create(['name' => $name, 'guard_name' => 'web', 'tenant_id' => null]);
                    $role->syncPermissions($definition['permissions']);
                }
            });
        } finally {
            setPermissionsTeamId($previousTeam);
            $registrar->forgetCachedPermissions();
        }
    }
}
