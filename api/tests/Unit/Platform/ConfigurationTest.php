<?php

declare(strict_types=1);

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

it('stores time in UTC and schedules jobs in Indian time', function () {
    expect(config('app.timezone'))->toBe('UTC')
        ->and(config('app.schedule_timezone'))->toBe('Asia/Kolkata')
        ->and(config('app.business_timezone'))->toBe('Asia/Kolkata');
});

it('limits anonymous API traffic to 120 a minute per IP and auth routes to 30', function () {
    $request = Request::create('/api/v1/health', server: ['REMOTE_ADDR' => '203.0.113.9']);

    /** @var Limit $api */
    $api = RateLimiter::limiter('api')($request);
    /** @var Limit $auth */
    $auth = RateLimiter::limiter('auth')($request);

    expect($api->maxAttempts)->toBe(120)->and($api->key)->toBe('ip:203.0.113.9')
        ->and($auth->maxAttempts)->toBe(30);
});

it('defines every Horizon queue the spec names, with PDF rendering capped at 2', function () {
    $queues = collect(config('horizon.defaults'))->pluck('queue')->flatten()->all();

    expect($queues)->toContain('critical', 'default', 'integrations', 'automations', 'reports', 'low', 'pdf', 'imports')
        ->and(config('horizon.defaults.supervisor-pdf.maxProcesses'))->toBe(2);
});

it('allows CORS credentials and never a wildcard origin', function () {
    expect(config('cors.supports_credentials'))->toBeTrue()
        ->and(config('cors.allowed_origins'))->not->toContain('*');
});
