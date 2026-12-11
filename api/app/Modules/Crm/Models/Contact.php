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
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property int|null $company_id
 * @property string $first_name
 * @property string|null $last_name
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $job_title
 * @property string|null $city
 * @property string|null $state
 * @property string $source
 * @property string $status
 * @property string $lifecycle
 * @property int|null $owner_id
 * @property Carbon|null $last_activity_at
 * @property string|null $ai_summary
 * @property int|null $lead_id
 * @property int|null $import_id
 * @property int|null $merged_into_id
 * @property int $lock_version
 * @property Carbon|null $anonymised_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Company|null $company
 */
final class Contact extends Model
{
    use CrmRecord, HasLockVersion, HasTags, RecordsHistory, SoftDeletes, StampsActors;

    public const STATUSES = ['New', 'Contacted', 'Qualified', 'Proposal', 'Customer', 'Lost'];

    public const LIFECYCLES = ['Opportunity', 'Customer', 'Repeat customer', 'Churned'];

    protected $fillable = ['company_id', 'first_name', 'last_name', 'name', 'email', 'phone', 'job_title', 'city', 'state', 'source', 'status', 'lifecycle', 'owner_id', 'last_activity_at', 'ai_summary', 'lead_id', 'import_id', 'merged_into_id'];

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return HasMany<Deal, $this> */
    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    protected static function booted(): void
    {
        self::saving(function (Contact $contact): void {
            $contact->name = trim($contact->first_name.' '.($contact->last_name ?? ''));
        });
    }

    protected function casts(): array
    {
        return ['last_activity_at' => 'datetime', 'lock_version' => 'integer'];
    }
}
