<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Models\Concerns\CrmRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One entry on a record's timeline (calls, messages, notes, stage changes, system events).
 *
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property string $type
 * @property string $title
 * @property string|null $body
 * @property array<string, mixed>|null $meta
 * @property int|null $actor_id
 * @property int|null $lead_id
 * @property int|null $contact_id
 * @property int|null $company_id
 * @property int|null $deal_id
 * @property int|null $ticket_id
 * @property Carbon $occurred_at
 */
final class Activity extends Model
{
    use CrmRecord;

    /** Types people log by hand; the rest are written by the system. */
    public const LOGGABLE = ['call', 'email', 'whatsapp', 'sms', 'note', 'meeting'];

    public const TYPES = ['call', 'email', 'whatsapp', 'sms', 'note', 'meeting', 'payment', 'stage', 'change', 'task', 'ticket', 'webinar', 'system'];

    protected $fillable = ['type', 'title', 'body', 'meta', 'actor_id', 'lead_id', 'contact_id', 'company_id', 'deal_id', 'ticket_id', 'occurred_at'];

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

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    protected function casts(): array
    {
        return ['meta' => 'array', 'occurred_at' => 'datetime'];
    }
}
