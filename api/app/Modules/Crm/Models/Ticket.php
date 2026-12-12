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
 * Support ticket MVP (D-029).
 *
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property string $number
 * @property string $subject
 * @property string|null $description
 * @property string $status
 * @property string $priority
 * @property int|null $contact_id
 * @property int|null $company_id
 * @property int|null $assignee_id
 * @property Carbon|null $due_at
 * @property Carbon|null $resolved_at
 * @property Carbon|null $closed_at
 * @property int|null $created_by
 * @property int $lock_version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Contact|null $contact
 * @property-read Company|null $company
 */
final class Ticket extends Model
{
    use CrmRecord, HasLockVersion, RecordsHistory, SoftDeletes, StampsActors;

    public const STATUSES = ['Open', 'Pending', 'Resolved', 'Closed'];

    public const PRIORITIES = ['Low', 'Medium', 'High', 'Urgent'];

    /** Due-by from priority (D-029), in hours. */
    public const DUE_HOURS = ['Urgent' => 4, 'High' => 24, 'Medium' => 72, 'Low' => 168];

    protected $fillable = ['number', 'subject', 'description', 'status', 'priority', 'contact_id', 'company_id', 'assignee_id', 'due_at', 'resolved_at', 'closed_at'];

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
        return ['due_at' => 'datetime', 'resolved_at' => 'datetime', 'closed_at' => 'datetime', 'lock_version' => 'integer'];
    }
}
