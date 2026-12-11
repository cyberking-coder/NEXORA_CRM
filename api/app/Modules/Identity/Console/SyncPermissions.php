<?php

declare(strict_types=1);

namespace App\Modules\Identity\Console;

use App\Modules\Identity\Support\Roles;
use Illuminate\Console\Command;

/** Run on every deploy: makes the database roles match config/permissions.php. */
final class SyncPermissions extends Command
{
    protected $signature = 'nexora:permissions:sync';

    protected $description = 'Create or update the system roles and permissions from config/permissions.php';

    public function handle(Roles $roles): int
    {
        $roles->sync();
        $this->components->info(count($roles->names()).' roles and '.count($roles->catalog()).' permissions are in sync.');

        return self::SUCCESS;
    }
}
