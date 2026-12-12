<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Support\Facades\DB;

final class TenantMembers implements Members
{
    /** @var array<int, array{id: string, name: string, email: string}> */
    private array $cache = [];

    public function __construct(private readonly Tenancy $tenancy) {}

    public function idOf(string $ulid): ?int
    {
        $id = DB::table('users')
            ->join('memberships', 'memberships.user_id', '=', 'users.id')
            ->where('memberships.tenant_id', $this->tenancy->require()->id)
            ->where('memberships.status', Membership::STATUS_ACTIVE)
            ->where('users.ulid', $ulid)
            ->value('users.id');

        return $id === null ? null : (int) $id;
    }

    public function describe(iterable $ids): array
    {
        $wanted = [];
        foreach ($ids as $id) {
            if ($id !== null && ! isset($this->cache[(int) $id])) {
                $wanted[] = (int) $id;
            }
        }
        if ($wanted !== []) {
            foreach (DB::table('users')->whereIn('id', array_unique($wanted))->get(['id', 'ulid', 'name', 'email']) as $row) {
                $this->cache[(int) $row->id] = ['id' => (string) $row->ulid, 'name' => (string) $row->name, 'email' => (string) $row->email];
            }
        }

        $out = [];
        foreach ($ids as $id) {
            if ($id !== null && isset($this->cache[(int) $id])) {
                $out[(int) $id] = $this->cache[(int) $id];
            }
        }

        return $out;
    }

    public function active(): array
    {
        $tenantId = $this->tenancy->require()->id;
        $rows = DB::table('users')
            ->join('memberships', 'memberships.user_id', '=', 'users.id')
            ->where('memberships.tenant_id', $tenantId)
            ->where('memberships.status', Membership::STATUS_ACTIVE)
            ->orderBy('users.name')
            ->get(['users.id', 'users.ulid', 'users.name', 'users.email']);

        $roles = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.tenant_id', $tenantId)
            ->where('model_has_roles.model_type', 'user')
            ->pluck('roles.name', 'model_has_roles.model_id');

        return array_values($rows->map(fn ($r) => [
            'internal_id' => (int) $r->id,
            'id' => (string) $r->ulid,
            'name' => (string) $r->name,
            'email' => (string) $r->email,
            'role' => isset($roles[$r->id]) ? (string) $roles[$r->id] : null,
        ])->all());
    }
}
