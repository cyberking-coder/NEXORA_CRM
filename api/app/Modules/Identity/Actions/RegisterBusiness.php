<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\Roles;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Support\Facades\DB;

/** Self-service sign-up: a new business on the trial plan, with the person as its Owner. */
final class RegisterBusiness
{
    public function __construct(private readonly Roles $roles, private readonly Tenancy $tenancy) {}

    /**
     * @param  array{name: string, email: string, password: string, company_name: string, phone?: string|null}  $data
     */
    public function handle(array $data): User
    {
        return DB::transaction(function () use ($data): User {
            $plan = Plan::query()->where('code', Plan::TRIAL)->firstOrFail();

            $tenant = Tenant::query()->create([
                'name' => $data['company_name'],
                'plan_id' => $plan->id,
                'status' => Tenant::STATUS_TRIAL,
                'trial_ends_at' => now()->addDays($plan->trial_days),
            ]);

            $user = User::query()->create([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
            ]);
            $user->forceFill(['password_changed_at' => now(), 'last_tenant_id' => $tenant->id])->save();

            $this->tenancy->run($tenant, fn () => Membership::query()->create([
                'user_id' => $user->id,
                'status' => Membership::STATUS_ACTIVE,
                'joined_at' => now(),
            ]));
            $this->roles->assign($user, $tenant, 'Owner');

            return $user;
        });
    }
}
