<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Models\Concerns\CrmRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A queued CSV/XLSX export; the file link expires after 24 hours (spec §7).
 *
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property string $entity
 * @property string $format
 * @property array<string, mixed>|null $query
 * @property string $status
 * @property int $row_count
 * @property int|null $file_id
 * @property string|null $error
 * @property int|null $created_by
 * @property Carbon|null $finished_at
 * @property Carbon|null $expires_at
 * @property Carbon $created_at
 * @property-read File|null $file
 */
final class Export extends Model
{
    use CrmRecord;

    public const ENTITIES = ['lead', 'contact', 'company', 'deal'];

    protected $fillable = ['entity', 'format', 'query', 'status', 'row_count', 'file_id', 'error', 'created_by', 'finished_at', 'expires_at'];

    /** @return BelongsTo<File, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    protected function casts(): array
    {
        return ['query' => 'array', 'finished_at' => 'datetime', 'expires_at' => 'datetime'];
    }
}
