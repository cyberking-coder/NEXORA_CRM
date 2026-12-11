<?php

declare(strict_types=1);

namespace App\Modules\Identity\Console;

use App\Modules\Identity\Support\Roles;
use Illuminate\Console\Command;

/** Writes docs/PERMISSIONS.md from config/permissions.php (a test fails if it is stale). */
final class WritePermissionsDoc extends Command
{
    protected $signature = 'nexora:permissions:doc {--check : Exit 1 if the file is out of date instead of writing it}';

    protected $description = 'Generate the role × permission matrix in docs/PERMISSIONS.md';

    public function handle(Roles $roles): int
    {
        $path = base_path('../docs/PERMISSIONS.md');
        $content = self::render($roles);

        if ($this->option('check')) {
            $same = is_file($path) && file_get_contents($path) === $content;
            $same ? $this->components->info('docs/PERMISSIONS.md is up to date.') : $this->components->error('docs/PERMISSIONS.md is out of date. Run php artisan nexora:permissions:doc.');

            return $same ? self::SUCCESS : self::FAILURE;
        }

        file_put_contents($path, $content);
        $this->components->info('Wrote docs/PERMISSIONS.md');

        return self::SUCCESS;
    }

    public static function render(Roles $roles): string
    {
        $names = $roles->names();
        $short = array_map(fn (string $n) => match ($n) {
            'Sales manager' => 'Sales mgr',
            'Read-only' => 'Read-only',
            default => $n,
        }, $names);

        $out = "# Permissions\n\n";
        $out .= "Generated from `api/config/permissions.php` by `php artisan nexora:permissions:doc`. Do not edit by hand.\n\n";
        $out .= "Effective access = the role's permissions in the current business ∩ the API token's abilities (for token requests). ";
        $out .= "Records a role sees in lists are limited by its visibility: **own** (records they own), **team** (their team's) or **all**.\n\n";
        $out .= "## Roles\n\n| Role | Visibility | Two-factor | Permissions | Description |\n|---|---|---|---|---|\n";
        foreach ($roles->definitions() as $name => $def) {
            $out .= sprintf("| %s | %s | %s | %d | %s |\n", $name, $def['visibility'], $roles->requiresTwoFactor($name) ? 'required' : 'optional', count($def['permissions']), $def['description']);
        }

        $out .= "\n## Matrix\n\n✓ = granted.\n";
        $groups = [];
        foreach ($roles->catalog() as $permission) {
            $groups[explode('.', $permission, 2)[0]][] = $permission;
        }
        foreach ($groups as $group => $permissions) {
            $out .= "\n### ".str_replace('_', ' ', ucfirst($group))."\n\n| Permission | ".implode(' | ', $short)." |\n|---|".str_repeat('---|', count($names))."\n";
            foreach ($permissions as $permission) {
                $cells = array_map(fn (string $role) => $roles->roleGrants($role, $permission) ? '✓' : '', $names);
                $out .= '| `'.$permission.'` | '.implode(' | ', $cells)." |\n";
            }
        }

        return $out;
    }
}
