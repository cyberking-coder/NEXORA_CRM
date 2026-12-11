<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Models\Concerns\CrmRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property string $entity
 * @property string $action
 * @property array<string, mixed>|null $payload
 * @property array<string, mixed>|null $query
 * @property string $status
 * @property int $total
 * @property int $processed
 * @property string|null $snapshot
 * @property string|null $error
 * @property int|null $created_by
 * @property Carbon|null $finished_at
 * @property Carbon|null $undone_at
 * @property Carbon $created_at
 */
final class BulkOperation extends Model
{
    use CrmRecord;

    protected $fillable = ['entity', 'action', 'payload', 'query', 'status', 'total', 'processed', 'snapshot', 'error', 'created_by', 'finished_at', 'undone_at'];

    protected $hidden = ['snapshot'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'query' => 'array', 'finished_at' => 'datetime', 'undone_at' => 'datetime'];
    }
}
