<?php

declare(strict_types=1);

namespace App\Modules\Identity\Database\Seeders;

use App\Modules\Identity\Support\Roles;
use Illuminate\Database\Seeder;

/** Reference data, safe to run in every environment (also run on deploy). */
final class RoleSeeder extends Seeder
{
    public function run(Roles $roles): void
    {
        $roles->sync();
    }
}
