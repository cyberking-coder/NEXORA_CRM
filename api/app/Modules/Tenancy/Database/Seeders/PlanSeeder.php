<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Database\Seeders;

use App\Modules\Tenancy\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * Reference data, safe to run in every environment. Paid plans and their prices are a
 * business decision listed in docs/APPROVALS.md and are added with Billing (Phase 9).
 */
final class PlanSeeder extends Seeder
{
    public function run(): void
    {
        Plan::query()->updateOrCreate(['code' => Plan::TRIAL], [
            'name' => 'Trial',
            'limits' => ['users' => 5, 'contacts' => 2000, 'storage_mb' => 1024, 'automations' => 5, 'api_tokens' => 5],
            'price_monthly' => 0,
            'trial_days' => 14,
            'is_public' => false,
        ]);
    }
}
