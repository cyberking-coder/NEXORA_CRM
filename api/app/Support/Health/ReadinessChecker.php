<?php

declare(strict_types=1);

namespace App\Support\Health;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Checks the services a request depends on. Used by GET /api/v1/health/ready (load balancer
 * and uptime monitor) and by `php artisan nexora:health`. Failure reasons go to the log, never
 * to the response.
 */
final class ReadinessChecker
{
    /** @return array<string, array{ok: bool, ms: int}> */
    public function run(): array
    {
        return [
            'database' => $this->check('database', fn () => DB::connection()->select('select 1')),
            'redis' => $this->check('redis', fn () => Redis::connection()->command('ping')),
            'cache' => $this->check('cache', function () {
                $key = 'health:'.Str::random(8);
                Cache::put($key, 'ok', 10);
                $ok = Cache::pull($key) === 'ok';
                if (! $ok) {
                    throw new \RuntimeException('Cache round trip returned a different value.');
                }
            }),
            'queue' => $this->check('queue', fn () => Queue::size('default')),
            'storage' => $this->check('storage', fn () => Storage::disk()->exists('.health')),
        ];
    }

    /** @param  Closure(): mixed  $probe
     * @return array{ok: bool, ms: int}
     */
    private function check(string $name, Closure $probe): array
    {
        $start = hrtime(true);
        try {
            $probe();
            $ok = true;
        } catch (Throwable $e) {
            $ok = false;
            Log::warning('Readiness check failed', ['check' => $name, 'error' => $e->getMessage()]);
        }

        return ['ok' => $ok, 'ms' => (int) round((hrtime(true) - $start) / 1_000_000)];
    }
}
