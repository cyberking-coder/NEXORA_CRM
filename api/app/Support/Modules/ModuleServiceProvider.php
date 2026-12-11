<?php

declare(strict_types=1);

namespace App\Support\Modules;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use ReflectionClass;

/**
 * Base provider for a module in app/Modules/{Name}. A module owns its routes, migrations,
 * models, actions and policies:
 *
 *     app/Modules/Crm/
 *       Providers/CrmServiceProvider.php   extends this class
 *       routes/api.php                     mounted under /api/v1 with the `api` middleware group
 *       routes/web.php                     browser redirects (OAuth), `web` middleware group
 *       Database/Migrations/               loaded automatically
 *       Actions/ Http/ Models/ Policies/ Jobs/ Events/
 *
 * Modules talk to each other through their public Actions and Events, never through another
 * module's models directly (checked by tests/Arch).
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $base = $this->modulePath();

        if (is_dir($base.'/Database/Migrations')) {
            $this->loadMigrationsFrom($base.'/Database/Migrations');
        }

        if (is_file($base.'/routes/api.php') && ! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->group($base.'/routes/api.php');
        }

        if (is_file($base.'/routes/web.php') && ! $this->app->routesAreCached()) {
            Route::middleware('web')->group($base.'/routes/web.php');
        }
    }

    protected function modulePath(): string
    {
        $file = (new ReflectionClass(static::class))->getFileName();

        return dirname((string) $file, 2);
    }
}
