<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Health\ReadinessChecker;
use Illuminate\Http\JsonResponse;

final class HealthController
{
    /** Liveness: the process answers. No dependencies are touched. */
    public function live(): JsonResponse
    {
        return new JsonResponse([
            'status' => 'ok',
            'version' => (string) config('app.version'),
            'time' => now()->toIso8601ZuluString(),
        ]);
    }

    /** Readiness: database, Redis, cache, queue and storage all answer. 503 if any does not. */
    public function ready(ReadinessChecker $checker): JsonResponse
    {
        $checks = $checker->run();
        $ok = collect($checks)->every(fn (array $c) => $c['ok']);

        return new JsonResponse([
            'status' => $ok ? 'ok' : 'unavailable',
            'version' => (string) config('app.version'),
            'checks' => $checks,
        ], $ok ? 200 : 503);
    }
}
