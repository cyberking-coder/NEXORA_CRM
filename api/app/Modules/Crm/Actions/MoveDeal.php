<?php

declare(strict_types=1);

namespace App\Modules\Crm\Actions;

use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\DealStage;
use App\Modules\Crm\Support\Notifier;
use App\Modules\Crm\Support\Timeline;
use App\Support\Http\ProblemException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Creating and moving deals on the board (D-006, D-025): position is a decimal between the
 * neighbours (one-row writes), the column is rebalanced when the gap gets too small, every
 * stage change is kept in deal_stage_history, and Won / Lost follow the stage kind.
 */
final class MoveDeal
{
    private const MIN_GAP = '0.0000010000';

    private const STEP = '1024';

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): Deal
    {
        return DB::transaction(function () use ($attributes): Deal {
            $stage = DealStage::query()->whereKey($attributes['stage_id'])->firstOrFail();
            $this->checkRequired($stage, $attributes);
            $first = Deal::query()->where('stage_id', $stage->id)->min('position');
            $deal = Deal::query()->create($attributes + [
                'position' => $first === null ? self::STEP : self::d($first)->minus(self::STEP)->toScale(10)->__toString(),
                'stage_entered_at' => now(),
            ] + $this->closedFields($stage, []));
            $this->history($deal, null, $stage);

            return $deal;
        });
    }

    /**
     * @param  array{value?: string|null, close_date?: string|null, lost_reason?: string|null, lost_note?: string|null}  $extra
     */
    public function move(Deal $deal, DealStage $stage, ?Deal $after, ?Deal $before, array $extra = []): Deal
    {
        if ($stage->pipeline_id !== $deal->pipeline_id) {
            throw new ProblemException(422, 'deal.wrong_pipeline', 'That stage belongs to another pipeline.');
        }
        if ($stage->kind === 'lost' && $deal->stage_id !== $stage->id && blank($extra['lost_reason'] ?? null)) {
            throw new ProblemException(422, 'validation.failed', 'Choose why the deal was lost.', null, ['lost_reason' => ['Choose why the deal was lost.']]);
        }

        return DB::transaction(function () use ($deal, $stage, $after, $before, $extra): Deal {
            $deal = Deal::query()->whereKey($deal->id)->lockForUpdate()->firstOrFail();
            $from = $deal->stage;
            $changes = array_filter([
                'value' => $extra['value'] ?? null,
                'close_date' => $extra['close_date'] ?? null,
            ], static fn ($v) => $v !== null);
            $this->checkRequired($stage, array_merge($deal->only(['value', 'close_date', 'contact_id', 'company_id']), $changes));

            $position = $this->positionBetween($stage, $after, $before, $deal->id);
            $attributes = $changes + ['stage_id' => $stage->id, 'position' => $position];
            if ($from->id !== $stage->id) {
                $attributes += ['stage_entered_at' => now()] + $this->closedFields($stage, $extra);
            }
            $deal->forceFill($attributes)->save();

            if ($from->id !== $stage->id) {
                $this->history($deal, $from, $stage);
                $title = $stage->kind === 'won' ? "Deal won: {$deal->name}" : ($stage->kind === 'lost' ? "Deal lost: {$deal->name}" : "{$deal->name} moved to {$stage->name}");
                Timeline::log('stage', $title, ['deal_id' => $deal->id, 'contact_id' => $deal->contact_id, 'company_id' => $deal->company_id], $stage->kind === 'lost' ? trim(($extra['lost_reason'] ?? '').' '.($extra['lost_note'] ?? '')) : null, ['from' => $from->key, 'to' => $stage->key]);
                if ($stage->kind !== 'open') {
                    Notifier::notify($deal->owner_id, 'deal', $title, "/pipeline?deal={$deal->ulid}");
                }
            }

            return $deal->refresh();
        });
    }

    /** @param array<string, mixed> $values */
    private function checkRequired(DealStage $stage, array $values): void
    {
        $missing = [];
        foreach ($stage->required_fields ?? [] as $field) {
            $value = $values[$field] ?? ($values[$field.'_id'] ?? null);
            if (blank($value) || ($field === 'value' && (float) $value <= 0)) {
                $missing[$field] = ["Needed before a deal can enter {$stage->name}."];
            }
        }
        if ($missing !== []) {
            throw new ProblemException(422, 'deal.required_fields', "Fill in the required details before moving to {$stage->name}.", null, $missing);
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function closedFields(DealStage $stage, array $extra): array
    {
        return match ($stage->kind) {
            'won' => ['won_at' => now(), 'lost_at' => null, 'lost_reason' => null, 'lost_note' => null, 'forecast_category' => 'closed'],
            'lost' => ['lost_at' => now(), 'won_at' => null, 'lost_reason' => $extra['lost_reason'] ?? null, 'lost_note' => $extra['lost_note'] ?? null, 'forecast_category' => 'omitted'],
            default => ['won_at' => null, 'lost_at' => null, 'lost_reason' => null, 'lost_note' => null, 'forecast_category' => 'pipeline'],
        };
    }

    private function positionBetween(DealStage $stage, ?Deal $after, ?Deal $before, int $self): string
    {
        $column = fn () => Deal::query()->where('stage_id', $stage->id)->whereKeyNot($self);
        $low = $after?->stage_id === $stage->id ? (string) $after->position : null;
        $high = $before?->stage_id === $stage->id ? (string) $before->position : null;

        if ($low === null && $high === null) {
            // Top of the column unless told otherwise.
            $min = $column()->min('position');

            return $min === null ? self::STEP : self::d($min)->minus(self::STEP)->toScale(10)->__toString();
        }
        if ($high === null) {
            $next = $column()->where('position', '>', $low)->min('position');
            if ($next === null) {
                return self::d($low)->plus(self::STEP)->toScale(10)->__toString();
            }
            $high = (string) $next;
        } elseif ($low === null) {
            $prev = $column()->where('position', '<', $high)->max('position');
            if ($prev === null) {
                return self::d($high)->minus(self::STEP)->toScale(10)->__toString();
            }
            $low = (string) $prev;
        }

        if (self::d($high)->minus(self::d($low))->isLessThan(self::MIN_GAP)) {
            $this->rebalance($stage, $self);

            return $this->positionBetween($stage, $after?->refresh(), $before?->refresh(), $self);
        }

        return self::d($low)->plus(self::d($high))->dividedBy(2, 10, RoundingMode::HALF_UP)->__toString();
    }

    private function rebalance(DealStage $stage, int $self): void
    {
        $i = 1;
        foreach (Deal::query()->where('stage_id', $stage->id)->whereKeyNot($self)->orderBy('position')->orderBy('id')->lockForUpdate()->pluck('id') as $id) {
            Deal::query()->whereKey($id)->update(['position' => BigDecimal::of(self::STEP)->multipliedBy($i++)->toScale(10)->__toString()]);
        }
    }

    private static function d(mixed $value): BigDecimal
    {
        return BigDecimal::of((string) $value);
    }

    private function history(Deal $deal, ?DealStage $from, DealStage $to): void
    {
        DB::table('deal_stage_history')->insert([
            'tenant_id' => $deal->tenant_id,
            'deal_id' => $deal->id,
            'from_stage_id' => $from?->id,
            'to_stage_id' => $to->id,
            'actor_id' => auth()->id(),
            'value' => $deal->value,
            'moved_at' => now(),
        ]);
    }
}
