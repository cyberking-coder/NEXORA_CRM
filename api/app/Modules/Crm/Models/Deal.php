<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Models\Concerns\CrmRecord;
use App\Modules\Crm\Models\Concerns\HasTags;
use App\Modules\Crm\Models\Concerns\StampsActors;
use App\Support\Audit\RecordsHistory;
use App\Support\Database\HasLockVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property int $pipeline_id
 * @property int $stage_id
 * @property string $name
 * @property string $value decimal string
 * @property string $currency
 * @property int|null $contact_id
 * @property int|null $company_id
 * @property int|null $lead_id
 * @property int|null $owner_id
 * @property string $priority
 * @property Carbon|null $close_date
 * @property string $position decimal string
 * @property string $forecast_category
 * @property Carbon|null $stage_entered_at
 * @property Carbon|null $won_at
 * @property Carbon|null $lost_at
 * @property string|null $lost_reason
 * @property string|null $lost_note
 * @property int $lock_version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read DealStage $stage
 * @property-read Pipeline $pipeline
 * @property-read Contact|null $contact
 * @property-read Company|null $company
 */
final class Deal extends Model
{
    use CrmRecord, HasLockVersion, HasTags, RecordsHistory, SoftDeletes, StampsActors;

    public const PRIORITIES = ['High', 'Medium', 'Low'];

    public const FORECAST_CATEGORIES = ['pipeline', 'best_case', 'commit', 'closed', 'omitted'];

    protected $fillable = ['pipeline_id', 'stage_id', 'name', 'value', 'currency', 'contact_id', 'company_id', 'lead_id', 'owner_id', 'priority', 'close_date', 'position', 'forecast_category', 'stage_entered_at', 'won_at', 'lost_at', 'lost_reason', 'lost_note'];

    /** @return BelongsTo<DealStage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(DealStage::class, 'stage_id');
    }

    /** @return BelongsTo<Pipeline, $this> */
    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(Pipeline::class);
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'position' => 'decimal:10',
            'close_date' => 'date',
            'stage_entered_at' => 'datetime',
            'won_at' => 'datetime',
            'lost_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }
}
