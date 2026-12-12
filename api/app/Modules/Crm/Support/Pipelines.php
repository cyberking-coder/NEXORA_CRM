<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

use App\Modules\Crm\Models\DealStage;
use App\Modules\Crm\Models\Pipeline;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Default pipelines (D-007): "Sales" and "Partnerships" with today's six stages. Created the
 * first time a tenant needs them, so existing businesses get them too.
 */
final class Pipelines
{
    public const DEFAULT_STAGES = [
        ['key' => 'new', 'name' => 'New lead', 'kind' => 'open', 'probability' => 10, 'colour' => 'neutral'],
        ['key' => 'qualified', 'name' => 'Qualified', 'kind' => 'open', 'probability' => 30, 'colour' => 'info'],
        ['key' => 'proposal', 'name' => 'Proposal', 'kind' => 'open', 'probability' => 50, 'colour' => 'primary'],
        ['key' => 'negotiation', 'name' => 'Negotiation', 'kind' => 'open', 'probability' => 70, 'colour' => 'warning'],
        ['key' => 'won', 'name' => 'Won', 'kind' => 'won', 'probability' => 100, 'colour' => 'success'],
        ['key' => 'lost', 'name' => 'Lost', 'kind' => 'lost', 'probability' => 0, 'colour' => 'danger'],
    ];

    /** @return Collection<int, Pipeline> */
    public static function all(): Collection
    {
        $pipelines = Pipeline::query()->with('stages')->orderBy('position')->get();
        if ($pipelines->isNotEmpty()) {
            return $pipelines;
        }

        DB::transaction(function (): void {
            // Another request may have seeded them meanwhile.
            if (Pipeline::query()->lockForUpdate()->exists()) {
                return;
            }
            foreach (['Sales', 'Partnerships'] as $i => $name) {
                $pipeline = Pipeline::query()->create(['name' => $name, 'is_default' => $i === 0, 'position' => $i]);
                foreach (self::DEFAULT_STAGES as $position => $stage) {
                    DealStage::query()->create($stage + ['pipeline_id' => $pipeline->id, 'position' => $position]);
                }
            }
        });

        return Pipeline::query()->with('stages')->orderBy('position')->get();
    }

    public static function default(): Pipeline
    {
        $all = self::all();

        /** @var Pipeline */
        return $all->firstWhere('is_default', true) ?? $all->first();
    }
}
