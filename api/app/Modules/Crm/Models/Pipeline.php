<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Models\Concerns\CrmRecord;
use App\Support\Audit\RecordsHistory;
use App\Support\Database\HasLockVersion;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property string $name
 * @property bool $is_default
 * @property int $position
 * @property int $lock_version
 * @property-read Collection<int, DealStage> $stages
 */
final class Pipeline extends Model
{
    use CrmRecord, HasLockVersion, RecordsHistory, SoftDeletes;

    protected $fillable = ['name', 'is_default', 'position'];

    /** @return HasMany<DealStage, $this> */
    public function stages(): HasMany
    {
        return $this->hasMany(DealStage::class)->orderBy('position');
    }

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'position' => 'integer', 'lock_version' => 'integer'];
    }
}
