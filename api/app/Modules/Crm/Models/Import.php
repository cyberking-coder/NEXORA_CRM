<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Models\Concerns\CrmRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A CSV/XLSX import (D-028): uploaded → mapped → queued → running → completed | failed, undoable
 * for 24 hours.
 *
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property string $entity
 * @property int $file_id
 * @property string $status
 * @property array{columns?: list<string>, sample?: list<list<string>>}|null $headers
 * @property array<string, string|null>|null $mapping
 * @property string $duplicate_policy
 * @property int $total_rows
 * @property int $processed_rows
 * @property int $created_count
 * @property int $updated_count
 * @property int $skipped_count
 * @property int $failed_count
 * @property int|null $report_file_id
 * @property string|null $error
 * @property int|null $created_by
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $previewed_at
 * @property Carbon|null $undone_at
 * @property Carbon $created_at
 * @property-read File $file
 * @property-read File|null $report
 */
final class Import extends Model
{
    use CrmRecord;

    public const ENTITIES = ['lead', 'contact', 'company'];

    public const MAX_ROWS = 50_000;

    public const CHUNK = 500;

    protected $fillable = ['entity', 'file_id', 'status', 'headers', 'mapping', 'duplicate_policy', 'total_rows', 'processed_rows', 'created_count', 'updated_count', 'skipped_count', 'failed_count', 'report_file_id', 'error', 'created_by', 'started_at', 'finished_at', 'undone_at'];

    /** @return BelongsTo<File, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    /** @return BelongsTo<File, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(File::class, 'report_file_id');
    }

    protected function casts(): array
    {
        return ['headers' => 'array', 'mapping' => 'array', 'previewed_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'undone_at' => 'datetime'];
    }
}
