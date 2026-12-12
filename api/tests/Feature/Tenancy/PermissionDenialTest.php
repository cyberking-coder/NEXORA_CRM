<?php

declare(strict_types=1);

use Illuminate\Routing\Route;

/*
| Contract (spec §16): every endpoint refuses a member whose role lacks its permission.
| For each business route guarded by `allowed:<permission>`, a member of a built-in role
| without that permission gets 403 auth.forbidden, before any record is looked up.
| Routes that check permissions inside the controller are covered by their own tests.
*/

/** @return array<string, array{0: string, 1: string, 2: string, 3: string}> method, uri, permission, role */
function guardedRoutes(): array
{
    $roles = config('permissions.roles');
    $cases = [];
    foreach (app('router')->getRoutes()->getRoutes() as $route) {
        /** @var Route $route */
        $middleware = $route->gatherMiddleware();
        if (! in_array('tenant.app', $middleware, true)) {
            continue;
        }
        foreach ($middleware as $m) {
            if (! is_string($m) || ! str_starts_with($m, 'allowed:')) {
                continue;
            }
            $permission = substr($m, 8);
            $role = collect($roles)->keys()->first(fn (string $r) => $r !== 'Owner' && ! in_array($permission, $roles[$r]['permissions'], true));
            if ($role === null) {
                continue; // every role has it
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $cases["{$method} {$route->uri()}"] = [$method, $route->uri(), $permission, $role];
            }
        }
    }
    ksort($cases);

    return $cases;
}

it('refuses members whose role lacks the route’s permission', function () {
    // Datasets are built before the app boots, so the routes are walked here instead.
    $tenant = $this->makeTenant();
    $wrong = [];
    $cases = guardedRoutes();
    $signedInAs = null;
    // One sign-in per role (sign-in is rate limited).
    foreach (collect($cases)->sortBy(fn ($c) => $c[3]) as $name => [$method, $uri, $permission, $role]) {
        if ($signedInAs !== $role) {
            $this->newBrowser()->signIn($this->makeMember($tenant, $role));
            $signedInAs = $role;
        }
        $url = '/'.preg_replace_callback('/\{(\w+)\}/', fn ($m) => match ($m[1]) {
            'type', 'entity' => 'contact',
            'token' => '1',
            default => '01J00000000000000000000000',
        }, $uri);
        $response = $this->json($method, $url, []);
        if ($response->status() !== 403 || $response->json('code') !== 'auth.forbidden') {
            $wrong[] = "{$name} as {$role} (needs {$permission}): {$response->status()}";
        }
    }

    expect($wrong)->toBe([])->and(count($cases))->toBeGreaterThanOrEqual(70);
});
