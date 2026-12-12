<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Models\Concerns\CrmRecord;
use App\Support\Audit\RecordsHistory;
use App\Support\Database\HasLockVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Rule-based lead scoring (spec §7): points when a field or behaviour matches.
 *
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property string $name
 * @property bool $active
 * @property string $field
 * @property string $operator
 * @property string|null $value
 * @property int $points
 * @property int $lock_version
 */
final class ScoringRule extends Model
{
    use CrmRecord, HasLockVersion, RecordsHistory, SoftDeletes;

    /** Lead fields and behaviours a rule can test. */
    public const FIELDS = ['source', 'campaign', 'utm_source', 'utm_medium', 'utm_campaign', 'city', 'state', 'job_title', 'company_name', 'has_email', 'has_phone', 'activity_count', 'activity_type'];

    public const OPERATORS = ['equals', 'not_equals', 'contains', 'in', 'is_true', 'gte'];

    protected $fillable = ['name', 'active', 'field', 'operator', 'value', 'points'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'points' => 'integer', 'lock_version' => 'integer'];
    }
}
