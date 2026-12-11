<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Writes the tenant it ran as to the cache, so a test can check job tenancy. */
final class RecordTenantJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $key) {}

    public function handle(Tenancy $tenancy): void
    {
        Cache::store('redis')->put($this->key, $tenancy->id() ?? 'none', 60);
    }
}
