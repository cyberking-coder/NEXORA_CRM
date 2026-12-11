<?php

declare(strict_types=1);

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\ForceJsonAccept;
use App\Http\Middleware\SecurityHeaders;
use App\Modules\Identity\Http\Middleware\EnsureTwoFactorEnrolled;
use App\Modules\Identity\Http\Middleware\RequirePermission;
use App\Modules\Identity\Http\Middleware\RequireSession;
use App\Modules\Identity\Http\Middleware\TrackSession;
use App\Modules\Tenancy\Http\Middleware\ResolveTenant;
use App\Support\Http\ProblemRenderer;
use App\Support\Idempotency\EnsureIdempotency;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind the load balancer / CDN: trust forwarded headers from private networks only.
        $middleware->trustProxies(at: ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '127.0.0.1']);

        $middleware->prepend(AssignRequestId::class);
        $middleware->append(SecurityHeaders::class);

        // Sanctum SPA cookie auth for the first-party app (D-031).
        $middleware->statefulApi();
        $middleware->api(prepend: [ForceJsonAccept::class]);
        $middleware->throttleApi('api');

        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'allowed' => RequirePermission::class,
            'two_factor' => EnsureTwoFactorEnrolled::class,
            'session.only' => RequireSession::class,
            'session.track' => TrackSession::class,
            'idempotent' => EnsureIdempotency::class,
        ]);

        // The signed-in person's own account: no business needed, 2FA set-up allowed.
        $middleware->group('account', ['auth:sanctum', 'session.track', 'tenant:optional']);
        // Everything inside a business (G1, D-031, D-040).
        $middleware->group('tenant.app', ['auth:sanctum', 'session.track', 'tenant', 'two_factor', 'idempotent']);

        // The tenant must be known before route-model binding runs, so bound models are
        // looked up inside the tenant (a record id from another tenant is a 404).
        $middleware->prependToPriorityList(SubstituteBindings::class, TrackSession::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolveTenant::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureTwoFactorEnrolled::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, RequireSession::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, RequirePermission::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureIdempotency::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Sentry is enabled only when SENTRY_LARAVEL_DSN is set.
        Integration::handles($exceptions);
        ProblemRenderer::register($exceptions);
    })->create();
