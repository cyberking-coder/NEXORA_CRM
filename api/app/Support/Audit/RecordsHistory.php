<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Contracts\Activity;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Field-level history of a business record (spec §5): every create, update and delete is
 * written to activity_log (log "records") with the actor, tenant, IP, and old → new values of
 * the fillable attributes that changed.
 *
 * @mixin Model
 */
trait RecordsHistory
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('records')
            ->logFillable()
            ->logExcept(['lock_version', 'updated_by', 'ai_summary'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function tapActivity(Activity $activity, string $eventName): void
    {
        if (! $activity instanceof Model) {
            return;
        }
        $activity->setAttribute('tenant_id', $this->getAttribute('tenant_id') ?? app(Tenancy::class)->id());
        $activity->setAttribute('ip_address', app()->runningInConsole() ? null : request()->ip());
    }
}
