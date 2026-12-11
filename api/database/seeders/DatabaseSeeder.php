<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Identity\Database\Seeders\RoleSeeder;
use App\Modules\Tenancy\Database\Seeders\PlanSeeder;
use Illuminate\Database\Seeder;

/**
 * Reference data only (plans, roles, permissions). Safe in every environment.
 * Demo businesses for staging come from `php artisan nexora:demo-tenant` (local and staging only).
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([PlanSeeder::class, RoleSeeder::class]);
    }
}
