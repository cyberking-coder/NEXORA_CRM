<?php

declare(strict_types=1);

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\ForceJsonAccept;
use App\Http\Middleware\SecurityHeaders;
use App\Support\Http\ProblemRenderer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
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
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Sentry is enabled only when SENTRY_LARAVEL_DSN is set.
        Integration::handles($exceptions);
        ProblemRenderer::register($exceptions);
    })->create();
