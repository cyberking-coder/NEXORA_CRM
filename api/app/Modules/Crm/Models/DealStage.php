<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Models\Concerns\CrmRecord;
use App\Support\Audit\RecordsHistory;
use App\Support\Database\HasLockVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property int $pipeline_id
 * @property string $key
 * @property string $name
 * @property string $kind open | won | lost
 * @property int $probability
 * @property int|null $rotting_days
 * @property list<string>|null $required_fields
 * @property string|null $colour
 * @property int $position
 * @property int $lock_version
 * @property-read Pipeline $pipeline
 */
final class DealStage extends Model
{
    use CrmRecord, HasLockVersion, RecordsHistory, SoftDeletes;

    public const MAX_PER_PIPELINE = 12;

    protected $fillable = ['pipeline_id', 'key', 'name', 'kind', 'probability', 'rotting_days', 'required_fields', 'colour', 'position'];

    /** @return BelongsTo<Pipeline, $this> */
    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(Pipeline::class);
    }

    public function isClosed(): bool
    {
        return $this->kind !== 'open';
    }

    protected function casts(): array
    {
        return ['required_fields' => 'array', 'probability' => 'integer', 'rotting_days' => 'integer', 'position' => 'integer', 'lock_version' => 'integer'];
    }
}
