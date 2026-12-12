<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Lead;
use Illuminate\Support\Carbon;

/** Writes timeline entries and keeps "last activity" on the related records current. */
final class Timeline
{
    /**
     * @param  array{lead_id?: int|null, contact_id?: int|null, company_id?: int|null, deal_id?: int|null, ticket_id?: int|null}  $links
     * @param  array<string, mixed>|null  $meta
     */
    public static function log(string $type, string $title, array $links, ?string $body = null, ?array $meta = null, ?int $actorId = null, ?Carbon $at = null): Activity
    {
        $at ??= now();
        $activity = Activity::query()->create(array_merge([
            'type' => $type,
            'title' => mb_substr($title, 0, 191),
            'body' => $body,
            'meta' => $meta,
            'actor_id' => $actorId ?? auth()->id(),
            'occurred_at' => $at,
        ], $links));

        // Only things people did count as "activity"; system entries don't.
        if (in_array($type, Activity::LOGGABLE, true)) {
            if (! empty($links['contact_id'])) {
                Contact::query()->whereKey($links['contact_id'])->update(['last_activity_at' => $at]);
            }
            if (! empty($links['lead_id'])) {
                Lead::query()->whereKey($links['lead_id'])->update(['last_activity_at' => $at]);
                if ($type !== 'note') {
                    // First real touch: stops "reassign if not contacted in N minutes".
                    Lead::query()->whereKey($links['lead_id'])->whereNull('first_contacted_at')->update(['first_contacted_at' => $at]);
                }
            }
        }

        return $activity;
    }
}
