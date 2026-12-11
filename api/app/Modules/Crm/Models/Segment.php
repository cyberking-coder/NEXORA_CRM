<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Models\Concerns\CrmRecord;
use App\Support\Database\HasLockVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A saved filter definition usable in lists, campaigns, automations and reports (spec §7).
 *
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property string $entity
 * @property string $name
 * @property array<string, mixed> $filters
 * @property int|null $created_by
 * @property int $lock_version
 */
final class Segment extends Model
{
    use CrmRecord, HasLockVersion, SoftDeletes;

    protected $fillable = ['entity', 'name', 'filters', 'created_by'];

    protected function casts(): array
    {
        return ['filters' => 'array', 'lock_version' => 'integer'];
    }
}
