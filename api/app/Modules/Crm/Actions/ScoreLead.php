<?php

declare(strict_types=1);

namespace App\Modules\Crm\Actions;

use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\CrmSettings;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\ScoringRule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Rule-based lead scoring (spec §7): the sum of matching rules' points, minus decay for each
 * period without activity, kept between 0 and 100, banded Hot / Warm / Cold.
 */
final class ScoreLead
{
    /** @var Collection<int, ScoringRule>|null */
    private ?Collection $rules = null;

    private ?CrmSettings $settings = null;

    /** @return array{score: int, band: string} */
    public function compute(Lead $lead, ?Carbon $now = null): array
    {
        $now ??= now();
        $this->rules ??= ScoringRule::query()->where('active', true)->get();
        $this->settings ??= CrmSettings::current();

        $activity = null;
        $score = 0;
        foreach ($this->rules as $rule) {
            if (in_array($rule->field, ['activity_count', 'activity_type'], true)) {
                $activity ??= array_values(Activity::query()->where('lead_id', $lead->id)->whereIn('type', Activity::LOGGABLE)->pluck('type')->map(strval(...))->all());
            }
            if ($this->matches($rule, $lead, $activity ?? [])) {
                $score += $rule->points;
            }
        }

        $days = (int) $this->settings->get('scoring.decay_days');
        $points = (int) $this->settings->get('scoring.decay_points');
        if ($days > 0 && $points > 0) {
            $since = $lead->last_activity_at ?? $lead->created_at ?? $now;
            $score -= (int) floor($since->diffInDays($now, true) / $days) * $points;
        }

        $score = max(0, min(100, $score));
        $band = $score >= (int) $this->settings->get('scoring.hot') ? 'Hot' : ($score >= (int) $this->settings->get('scoring.warm') ? 'Warm' : 'Cold');

        return ['score' => $score, 'band' => $band];
    }

    public function apply(Lead $lead, ?Carbon $now = null): void
    {
        $result = $this->compute($lead, $now);
        if ($result['score'] !== $lead->score || $result['band'] !== $lead->score_band) {
            // Quiet write: a score change is derived data, not a person's edit.
            Lead::query()->whereKey($lead->id)->update(['score' => $result['score'], 'score_band' => $result['band']]);
            $lead->score = $result['score'];
            $lead->score_band = $result['band'];
        }
    }

    /** @param list<string> $activityTypes */
    private function matches(ScoringRule $rule, Lead $lead, array $activityTypes): bool
    {
        $value = (string) ($rule->value ?? '');

        return match ($rule->field) {
            'has_email' => $lead->email !== null && $lead->email !== '',
            'has_phone' => $lead->phone !== null && $lead->phone !== '',
            'activity_count' => count($activityTypes) >= (int) $value,
            'activity_type' => in_array($value, $activityTypes, true),
            default => $this->compare(mb_strtolower((string) ($lead->getAttribute($rule->field) ?? '')), $rule->operator, mb_strtolower($value)),
        };
    }

    private function compare(string $actual, string $operator, string $expected): bool
    {
        return match ($operator) {
            'equals' => $actual === $expected,
            'not_equals' => $actual !== $expected,
            'contains' => $expected !== '' && str_contains($actual, $expected),
            'in' => in_array($actual, array_map('trim', explode(',', $expected)), true),
            'is_true' => $actual !== '',
            'gte' => is_numeric($actual) && (float) $actual >= (float) $expected,
            default => false,
        };
    }
}
