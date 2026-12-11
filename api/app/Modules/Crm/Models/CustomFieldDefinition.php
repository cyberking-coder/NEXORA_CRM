<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Models\Concerns\CrmRecord;
use App\Support\Audit\RecordsHistory;
use App\Support\Database\HasLockVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property string $entity lead | contact | company | deal
 * @property string $key
 * @property string $label
 * @property string $type text | number | date | select | multiselect | boolean
 * @property list<string>|null $options
 * @property bool $required
 * @property int $position
 * @property int $lock_version
 */
final class CustomFieldDefinition extends Model
{
    use CrmRecord, HasLockVersion, RecordsHistory, SoftDeletes;

    public const ENTITIES = ['lead', 'contact', 'company', 'deal'];

    public const TYPES = ['text', 'number', 'date', 'select', 'multiselect', 'boolean'];

    public const MAX_PER_ENTITY = 50;

    protected $fillable = ['entity', 'key', 'label', 'type', 'options', 'required', 'position'];

    protected function casts(): array
    {
        return ['options' => 'array', 'required' => 'boolean', 'position' => 'integer', 'lock_version' => 'integer'];
    }
}
