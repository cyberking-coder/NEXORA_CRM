<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Health\ReadinessChecker;
use Illuminate\Console\Command;

/** Container health check for workers and the scheduler: exits 1 if a dependency is down. */
final class HealthCommand extends Command
{
    protected $signature = 'nexora:health';

    protected $description = 'Check database, Redis, cache, queue and storage';

    public function handle(ReadinessChecker $checker): int
    {
        $checks = $checker->run();
        $this->table(['Check', 'OK', 'ms'], collect($checks)->map(fn (array $c, string $name) => [$name, $c['ok'] ? 'yes' : 'NO', $c['ms']])->values()->all());

        return collect($checks)->every(fn (array $c) => $c['ok']) ? self::SUCCESS : self::FAILURE;
    }
}
