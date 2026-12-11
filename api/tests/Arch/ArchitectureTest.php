<?php

declare(strict_types=1);
use App\Support\Modules\ModuleServiceProvider;

it('declares strict types in every application file', function () {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/app'));
    $missing = [];
    foreach ($files as $file) {
        if ($file->getExtension() === 'php' && ! str_contains((string) file_get_contents($file->getPathname()), 'declare(strict_types=1);')) {
            $missing[] = $file->getPathname();
        }
    }

    expect($missing)->toBe([]);
});

arch('no debugging helpers in application code')
    ->expect(['dd', 'dump', 'ddd', 'ray', 'var_dump', 'print_r', 'die', 'exit'])
    ->not->toBeUsed();

arch('application code never uses Laravel test fakes')
    ->expect('App')
    ->not->toUse('Illuminate\Support\Testing\Fakes');

it('registers every module through a final provider that extends the module base', function () {
    $root = dirname(__DIR__, 2);
    $providers = require $root.'/bootstrap/providers.php';

    foreach (glob($root.'/app/Modules/*', GLOB_ONLYDIR) ?: [] as $dir) {
        $name = basename($dir);
        $class = "App\\Modules\\{$name}\\Providers\\{$name}ServiceProvider";

        expect(class_exists($class))->toBeTrue("{$class} is missing")
            ->and(is_subclass_of($class, ModuleServiceProvider::class))->toBeTrue()
            ->and((new ReflectionClass($class))->isFinal())->toBeTrue()
            ->and($providers)->toContain($class);
    }
});

// Modules talk through contracts (D-072): CRM reads people via Identity\Contracts (Viewer,
// Members), never Identity's models, controllers or internals.
arch('CRM uses Identity only through its contracts')
    ->expect('App\Modules\Crm')
    ->not->toUse([
        'App\Modules\Identity\Models',
        'App\Modules\Identity\Http',
        'App\Modules\Identity\Actions',
        'App\Modules\Identity\Support',
    ]);

arch('Identity and Tenancy do not depend on CRM')
    ->expect(['App\Modules\Identity', 'App\Modules\Tenancy'])
    ->not->toUse('App\Modules\Crm');
