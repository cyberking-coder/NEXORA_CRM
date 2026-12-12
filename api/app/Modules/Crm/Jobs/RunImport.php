<?php

declare(strict_types=1);

namespace App\Modules\Crm\Jobs;

use App\Modules\Crm\Actions\ImportRecords;
use App\Modules\Crm\Models\Import;
use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/** Runs a queued import; one at a time per business (D-044). */
final class RunImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 850;

    public function __construct(public int $id)
    {
        $this->onConnection(config('queue.default') === 'redis' ? 'redis-long' : null);
        $this->onQueue('imports');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('import-tenant-'.app(Tenancy::class)->id()))->releaseAfter(30)->expireAfter($this->timeout)];
    }

    public function handle(ImportRecords $action): void
    {
        $record = Import::query()->find($this->id);
        if ($record === null || ! in_array($record->status, ['queued', 'uploaded'], true)) {
            return;
        }
        $action->run($record);
    }
}
