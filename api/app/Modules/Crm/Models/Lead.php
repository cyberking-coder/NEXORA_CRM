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
 * @property string $first_name
 * @property string|null $last_name
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $company_name
 * @property string|null $job_title
 * @property string|null $city
 * @property string|null $state
 * @property string $source
 * @property string|null $campaign
 * @property string|null $utm_source
 * @property string|null $utm_medium
 * @property string|null $utm_campaign
 * @property string|null $utm_term
 * @property string|null $utm_content
 * @property string $status
 * @property string|null $unqualified_reason
 * @property string $lifecycle
 * @property int $score
 * @property string $score_band
 * @property int|null $owner_id
 * @property int|null $assignment_rule_id
 * @property Carbon|null $assigned_at
 * @property Carbon|null $first_contacted_at
 * @property Carbon|null $last_activity_at
 * @property Carbon|null $converted_at
 * @property int|null $converted_contact_id
 * @property int|null $converted_company_id
 * @property int|null $converted_deal_id
 * @property int|null $import_id
 * @property int|null $merged_into_id
 * @property int $lock_version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class Lead extends Model
{
    use CrmRecord, HasLockVersion, HasTags, RecordsHistory, SoftDeletes, StampsActors;

    public const STATUSES = ['New', 'Attempted', 'Contacted', 'Qualified', 'Unqualified', 'Converted'];

    public const SOURCES = ['Meta ads', 'Google ads', 'Website', 'WhatsApp', 'Referral', 'Walk-in', 'Import', 'IndiaMART', 'Webinar'];

    protected $fillable = ['first_name', 'last_name', 'name', 'email', 'phone', 'company_name', 'job_title', 'city', 'state', 'source', 'campaign', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'status', 'unqualified_reason', 'lifecycle', 'score', 'score_band', 'owner_id', 'assignment_rule_id', 'assigned_at', 'first_contacted_at', 'last_activity_at', 'converted_at', 'converted_contact_id', 'converted_company_id', 'converted_deal_id', 'import_id', 'merged_into_id'];

    public function isConverted(): bool
    {
        return $this->status === 'Converted';
    }

    protected static function booted(): void
    {
        self::saving(function (Lead $lead): void {
            $lead->name = trim($lead->first_name.' '.($lead->last_name ?? ''));
        });
    }

    /** @return BelongsTo<Contact, $this> */
    public function convertedContact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'converted_contact_id');
    }

    /** @return BelongsTo<Deal, $this> */
    public function convertedDeal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'converted_deal_id');
    }

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'assigned_at' => 'datetime',
            'first_contacted_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'converted_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }
}
