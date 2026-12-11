<?php

declare(strict_types=1);

namespace App\Modules\Crm\Actions;

use App\Modules\Crm\Models\AssignmentRule;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Support\Notifier;
use App\Modules\Crm\Support\Timeline;
use App\Modules\Identity\Contracts\Members;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Lead assignment rules (spec §7): the first active rule whose conditions match and whose
 * working hours (IST) include now picks an owner by round-robin, by load (fewest open leads)
 * or a named user. With no match the lead stays with whoever created it.
 */
final class AssignLead
{
    public function __construct(private readonly Members $members) {}

    /**
     * Assigns an owner to a lead that has none. Returns the chosen user id.
     *
     * @param  list<int>  $exclude  users who must not get it (reassignment)
     */
    public function assign(Lead $lead, array $exclude = [], ?Carbon $now = null): ?int
    {
        $now ??= now();
        $activeIds = array_map(static fn (array $m) => $m['internal_id'], $this->members->active());

        foreach (AssignmentRule::query()->where('active', true)->orderBy('position')->orderBy('id')->get() as $rule) {
            if (! $this->matches($rule, $lead) || ! $this->withinHours($rule, $now)) {
                continue;
            }
            $candidates = array_values(array_diff(array_intersect(array_map('intval', $rule->user_ids), $activeIds), $exclude));
            if ($candidates === []) {
                continue;
            }
            $owner = $this->pick($rule, $candidates);
            $this->apply($lead, $owner, $rule, $now);

            return $owner;
        }

        return null;
    }

    public function matches(AssignmentRule $rule, Lead $lead): bool
    {
        $c = $rule->conditions ?? [];
        $in = static fn (?string $value, array $list) => $list === [] || ($value !== null && in_array(mb_strtolower(trim($value)), array_map(static fn ($v) => mb_strtolower(trim((string) $v)), $list), true));

        return $in($lead->source, $c['sources'] ?? [])
            && $in($lead->state, $c['states'] ?? [])
            && $in($lead->city, $c['cities'] ?? []);
    }

    public function withinHours(AssignmentRule $rule, Carbon $now): bool
    {
        $hours = $rule->working_hours;
        if (empty($hours)) {
            return true;
        }
        $local = $now->copy()->setTimezone('Asia/Kolkata');
        if (! in_array($local->dayOfWeekIso, $hours['days'], true)) {
            return false;
        }
        $time = $local->format('H:i');

        return $time >= $hours['start'] && $time < $hours['end'];
    }

    /** @param non-empty-list<int> $candidates */
    private function pick(AssignmentRule $rule, array $candidates): int
    {
        return match ($rule->strategy) {
            'load' => $this->leastLoaded($candidates),
            'user' => $candidates[0],
            default => DB::transaction(function () use ($rule, $candidates): int {
                $cursor = (int) AssignmentRule::query()->whereKey($rule->id)->lockForUpdate()->value('cursor');
                AssignmentRule::query()->whereKey($rule->id)->update(['cursor' => $cursor + 1]);

                return $candidates[$cursor % count($candidates)];
            }),
        };
    }

    /** @param non-empty-list<int> $candidates */
    private function leastLoaded(array $candidates): int
    {
        $open = Lead::query()->whereIn('owner_id', $candidates)->whereNotIn('status', ['Converted', 'Unqualified'])
            ->groupBy('owner_id')->pluck(DB::raw('count(*)'), 'owner_id');
        usort($candidates, static fn (int $a, int $b) => ((int) ($open[$a] ?? 0) <=> (int) ($open[$b] ?? 0)) ?: $a <=> $b);

        return $candidates[0];
    }

    private function apply(Lead $lead, int $owner, AssignmentRule $rule, Carbon $now): void
    {
        $previous = $lead->owner_id;
        $lead->forceFill(['owner_id' => $owner, 'assignment_rule_id' => $rule->id, 'assigned_at' => $now])->save();
        $name = $this->members->describe([$owner])[$owner]['name'] ?? 'a teammate';
        Timeline::log('system', $previous === null ? "Assigned to {$name} by rule “{$rule->name}”" : "Reassigned to {$name} (not contacted in time)", ['lead_id' => $lead->id], null, ['rule' => $rule->ulid], null, $now);
        Notifier::notify($owner, 'lead', "New lead assigned to you: {$lead->name}", "/leads/{$lead->ulid}");
    }
}
