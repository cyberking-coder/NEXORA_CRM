<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Contracts\Activity;

/**
 * Security and settings audit trail (activity_log), always stamped with the tenant and the
 * caller's IP. Business-record history uses the same table from Phase 3.
 *
 *     Audit::record('auth.login', $user, ['method' => 'password']);
 */
final class Audit
{
    /**
     * @param  array<string, mixed>  $properties  never passwords, tokens or codes
     */
    public static function record(
        string $event,
        ?Model $subject = null,
        array $properties = [],
        ?Authenticatable $causer = null,
        ?int $tenantId = null,
    ): void {
        $causer ??= auth()->user();
        $tenantId ??= app(Tenancy::class)->id();

        $logger = activity('security')->event($event)->withProperties($properties);
        if ($subject !== null) {
            $logger->performedOn($subject);
        }
        if ($causer instanceof Model) {
            $logger->causedBy($causer);
        }

        $logger->tap(function (Activity $activity) use ($tenantId): void {
            if ($activity instanceof Model) {
                $activity->setAttribute('tenant_id', $tenantId);
                $activity->setAttribute('ip_address', request()->ip());
            }
        })->log($event);
    }
}
