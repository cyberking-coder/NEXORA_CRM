<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Models\Concerns\CrmRecord;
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
 * @property string $title
 * @property string|null $notes
 * @property string $priority
 * @property Carbon $due_at
 * @property Carbon|null $done_at
 * @property int|null $assignee_id
 * @property int|null $lead_id
 * @property int|null $contact_id
 * @property int|null $company_id
 * @property int|null $deal_id
 * @property int|null $ticket_id
 * @property int|null $created_by
 * @property int $lock_version
 * @property Carbon $created_at
 * @property-read Contact|null $contact
 * @property-read Deal|null $deal
 * @property-read Lead|null $lead
 */
final class Task extends Model
{
    use CrmRecord, HasLockVersion, RecordsHistory, SoftDeletes, StampsActors;

    protected $fillable = ['title', 'notes', 'priority', 'due_at', 'done_at', 'assignee_id', 'lead_id', 'contact_id', 'company_id', 'deal_id', 'ticket_id'];

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<Deal, $this> */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'done_at' => 'datetime', 'lock_version' => 'integer'];
    }
}
