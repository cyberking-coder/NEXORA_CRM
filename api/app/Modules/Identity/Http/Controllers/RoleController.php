<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Support\Roles;
use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/** The seven system roles and the permission catalog (read-only in Phase 2). */
final class RoleController
{
    public function __construct(private readonly Roles $roles, private readonly Tenancy $tenancy) {}

    public function index(): JsonResponse
    {
        $counts = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->join('memberships', function ($join) {
                $join->on('memberships.user_id', '=', 'model_has_roles.model_id')
                    ->on('memberships.tenant_id', '=', 'model_has_roles.tenant_id');
            })
            ->where('model_has_roles.tenant_id', $this->tenancy->id())
            ->groupBy('roles.name')
            ->pluck(DB::raw('count(*)'), 'roles.name');

        $data = [];
        foreach ($this->roles->definitions() as $name => $definition) {
            $data[] = [
                'name' => $name,
                'description' => $definition['description'],
                'visibility' => $definition['visibility'],
                'two_factor_required' => $this->roles->requiresTwoFactor($name),
                'permissions' => $definition['permissions'],
                'members' => (int) ($counts[$name] ?? 0),
            ];
        }

        return new JsonResponse(['data' => $data]);
    }

    public function permissions(): JsonResponse
    {
        $groups = [];
        foreach ($this->roles->catalog() as $permission) {
            [$resource] = explode('.', $permission, 2);
            $groups[$resource][] = $permission;
        }

        return new JsonResponse(['data' => $groups]);
    }
}
