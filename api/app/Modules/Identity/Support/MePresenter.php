<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\PersonalAccessToken;
use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\Tenancy;

/** The GET /me bootstrap: who is signed in, where, and what they may do. */
final class MePresenter
{
    public function __construct(private readonly Roles $roles, private readonly Tenancy $tenancy) {}

    /** @return array<string, mixed> */
    public function present(User $user): array
    {
        $tenant = $this->tenancy->current();
        $role = $tenant === null ? null : $user->roleName();
        $membership = $tenant === null ? null : $user->membership();

        $permissions = $tenant !== null && $tenant->isUsable() ? $this->roles->permissionsOf($role) : [];
        $token = $user->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $permissions = array_values(array_filter($permissions, fn (string $p) => $token->can($p)));
        }

        return [
            'user' => [
                'id' => $user->ulid,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'email_verified' => $user->email_verified_at !== null,
                'two_factor_enabled' => $user->hasTwoFactor(),
                'has_password' => $user->password !== null,
                'created_at' => $user->created_at->toIso8601String(),
            ],
            'tenant' => $tenant === null ? null : self::tenant($tenant),
            'membership' => $membership === null ? null : [
                'id' => $membership->ulid,
                'role' => $role,
                'visibility' => $this->roles->visibilityOf($role),
                'team' => $membership->team === null ? null : ['id' => $membership->team->ulid, 'name' => $membership->team->name],
                'lock_version' => $membership->lock_version,
            ],
            'permissions' => $permissions,
            'two_factor_required' => $this->roles->requiresTwoFactor($role),
            'tenants' => $this->tenants($user),
        ];
    }

    /** @return array<string, mixed> */
    public static function tenant(Tenant $tenant): array
    {
        return [
            'id' => $tenant->ulid,
            'name' => $tenant->name,
            'legal_name' => $tenant->legal_name,
            'gstin' => $tenant->gstin,
            'state_code' => $tenant->state_code,
            'billing_address' => $tenant->billing_address,
            'status' => $tenant->status,
            'trial_ends_at' => $tenant->trial_ends_at?->toIso8601String(),
            'timezone' => $tenant->timezone,
            'fy_start_month' => $tenant->fy_start_month,
            'currency' => $tenant->currency,
            'plan' => ['code' => $tenant->plan->code, 'name' => $tenant->plan->name],
            'lock_version' => $tenant->lock_version,
        ];
    }

    /** @return list<array{id: string, name: string, role: string|null, status: string, current: bool}> */
    private function tenants(User $user): array
    {
        $memberships = $user->memberships()
            ->where('status', Membership::STATUS_ACTIVE)
            ->get();
        $tenants = Tenant::query()->whereIn('id', $memberships->pluck('tenant_id'))->orderBy('name')->get();

        return array_values($tenants->map(fn (Tenant $t) => [
            'id' => $t->ulid,
            'name' => $t->name,
            'role' => $this->roles->roleIn($user, $t->id),
            'status' => $t->status,
            'current' => $t->id === $this->tenancy->id(),
        ])->all());
    }
}
