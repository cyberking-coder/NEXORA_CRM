<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Models\Concerns\CrmRecord;
use App\Support\Audit\RecordsHistory;
use App\Support\Database\HasLockVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Lead assignment rule (spec §7): first matching active rule wins, in position order.
 *
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property string $name
 * @property bool $active
 * @property int $position
 * @property array{sources?: list<string>, states?: list<string>, cities?: list<string>}|null $conditions
 * @property string $strategy round_robin | load | user
 * @property list<int> $user_ids
 * @property array{days: list<int>, start: string, end: string}|null $working_hours
 * @property int|null $reassign_after_minutes
 * @property int $cursor
 * @property int $lock_version
 */
final class AssignmentRule extends Model
{
    use CrmRecord, HasLockVersion, RecordsHistory, SoftDeletes;

    public const STRATEGIES = ['round_robin', 'load', 'user'];

    protected $fillable = ['name', 'active', 'position', 'conditions', 'strategy', 'user_ids', 'working_hours', 'reassign_after_minutes', 'cursor'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'position' => 'integer', 'conditions' => 'array', 'user_ids' => 'array', 'working_hours' => 'array', 'reassign_after_minutes' => 'integer', 'cursor' => 'integer', 'lock_version' => 'integer'];
    }
}
