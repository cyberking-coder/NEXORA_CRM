<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Http\Presenters\CrmPresenter;
use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\DealStage;
use App\Modules\Crm\Models\Pipeline;
use App\Modules\Crm\Support\Pipelines;
use App\Modules\Tenancy\Support\Tenancy;
use App\Support\Audit\Audit;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Settings → Pipelines (D-007, D-025): pipelines and their ordered stages. */
final class PipelineController
{
    public const REQUIRABLE = ['value', 'close_date', 'contact', 'company'];

    public function __construct(private readonly CrmPresenter $present) {}

    public function index(): JsonResponse
    {
        return new JsonResponse(['data' => Pipelines::all()->map(fn (Pipeline $p) => $this->present->pipeline($p))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        Pipelines::all();
        $data = $request->validate(['name' => ['required', 'string', 'max:80', Rule::unique('pipelines', 'name')->where('tenant_id', $this->tenantId())->whereNull('deleted_at')]]);
        if (Pipeline::query()->count() >= 20) {
            throw new ProblemException(422, 'pipelines.limit', 'A business can have up to 20 pipelines.');
        }
        $pipeline = DB::transaction(function () use ($data): Pipeline {
            $pipeline = Pipeline::query()->create(['name' => $data['name'], 'is_default' => false, 'position' => (int) Pipeline::query()->max('position') + 1]);
            foreach (Pipelines::DEFAULT_STAGES as $position => $stage) {
                DealStage::query()->create($stage + ['pipeline_id' => $pipeline->id, 'position' => $position]);
            }

            return $pipeline;
        });
        Audit::record('pipelines.created', $pipeline);

        return new JsonResponse(['data' => $this->present->pipeline($pipeline->load('stages'))], 201);
    }

    public function update(Request $request, string $pipeline): JsonResponse
    {
        $record = $this->find($pipeline);
        $data = $request->validate([
            'lock_version' => ['required', 'integer'],
            'name' => ['sometimes', 'string', 'max:80', Rule::unique('pipelines', 'name')->where('tenant_id', $this->tenantId())->whereNull('deleted_at')->ignore($record->id)],
            'is_default' => ['sometimes', 'accepted'],
        ]);
        DB::transaction(function () use ($record, $data): void {
            if (! empty($data['is_default'])) {
                Pipeline::query()->whereKeyNot($record->id)->update(['is_default' => false]);
            }
            $record->updateLocked((int) $data['lock_version'], array_intersect_key($data, array_flip(['name'])) + (empty($data['is_default']) ? [] : ['is_default' => true]));
        });

        return new JsonResponse(['data' => $this->present->pipeline($record->refresh()->load('stages'))]);
    }

    public function destroy(string $pipeline): Response
    {
        $record = $this->find($pipeline);
        if ($record->is_default) {
            throw new ProblemException(409, 'pipelines.default', 'The default pipeline can’t be deleted.', 'Make another pipeline the default first.');
        }
        if (Deal::query()->where('pipeline_id', $record->id)->exists()) {
            throw new ProblemException(409, 'pipelines.in_use', 'This pipeline still has deals.', 'Move or delete its deals first.');
        }
        $record->delete();
        Audit::record('pipelines.deleted', $record);

        return response()->noContent();
    }

    /**
     * Replace the ordered stage list. Existing stages keep their id (and key); a removed stage
     * must be empty or name where its deals go. Exactly one Won and one Lost stage, max 12.
     */
    public function stages(Request $request, string $pipeline): JsonResponse
    {
        $record = $this->find($pipeline);
        $data = $request->validate([
            'lock_version' => ['required', 'integer'],
            'stages' => ['required', 'array', 'min:3', 'max:'.DealStage::MAX_PER_PIPELINE],
            'stages.*.id' => ['nullable', 'string', 'size:26'],
            'stages.*.name' => ['required', 'string', 'max:40', 'distinct:ignore_case'],
            'stages.*.kind' => ['required', Rule::in(['open', 'won', 'lost'])],
            'stages.*.probability' => ['required', 'integer', 'min:0', 'max:100'],
            'stages.*.rotting_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'stages.*.required_fields' => ['nullable', 'array'],
            'stages.*.required_fields.*' => [Rule::in(self::REQUIRABLE)],
            'stages.*.colour' => ['nullable', Rule::in(['neutral', 'info', 'primary', 'warning', 'success', 'danger'])],
            'move_deals' => ['nullable', 'array'],
            'move_deals.*' => ['string', 'size:26'],
        ]);
        $kinds = array_count_values(array_column($data['stages'], 'kind'));
        if (($kinds['won'] ?? 0) !== 1 || ($kinds['lost'] ?? 0) !== 1 || ($kinds['open'] ?? 0) < 1) {
            throw ValidationException::withMessages(['stages' => ['A pipeline needs at least one open stage, one Won stage and one Lost stage.']]);
        }

        DB::transaction(function () use ($record, $data): void {
            $locked = Pipeline::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
            if ($locked->lock_version !== (int) $data['lock_version']) {
                throw new ProblemException(409, 'record.stale', 'Someone else changed this pipeline.', 'Reload to see their changes, then try again.');
            }
            $existing = DealStage::query()->where('pipeline_id', $record->id)->get()->keyBy('ulid');
            $kept = [];
            $usedKeys = [];
            foreach ($data['stages'] as $position => $input) {
                $stage = isset($input['id']) ? $existing->get($input['id']) : null;
                if (isset($input['id']) && $stage === null) {
                    throw ValidationException::withMessages(["stages.{$position}.id" => ['This stage isn’t part of the pipeline.']]);
                }
                $attributes = [
                    'name' => $input['name'],
                    'kind' => $input['kind'],
                    'probability' => $input['kind'] === 'won' ? 100 : ($input['kind'] === 'lost' ? 0 : $input['probability']),
                    'rotting_days' => $input['kind'] === 'open' ? ($input['rotting_days'] ?? null) : null,
                    'required_fields' => array_values(array_unique($input['required_fields'] ?? [])),
                    'colour' => $input['colour'] ?? 'neutral',
                    'position' => 100 + $position, // temporary, avoids clashes while reordering
                ];
                if ($stage === null) {
                    $key = $this->uniqueKey($input['name'], array_merge(DealStage::withTrashed()->where('pipeline_id', $record->id)->pluck('key')->map(strval(...))->values()->all(), $usedKeys));
                    $stage = DealStage::query()->create($attributes + ['pipeline_id' => $record->id, 'key' => $key]);
                } else {
                    $stage->forceFill($attributes)->save();
                }
                $usedKeys[] = $stage->key;
                $kept[$stage->id] = $position;
            }

            foreach ($existing->reject(fn (DealStage $s) => isset($kept[$s->id])) as $removed) {
                $count = Deal::query()->where('stage_id', $removed->id)->count();
                if ($count > 0) {
                    $target = $data['move_deals'][$removed->ulid] ?? null;
                    $targetStage = $target === null ? null : DealStage::query()->where('pipeline_id', $record->id)->where('ulid', $target)->first();
                    if ($targetStage === null || ! isset($kept[$targetStage->id])) {
                        throw new ProblemException(409, 'stages.in_use', "“{$removed->name}” still has {$count} deals.", 'Choose a stage to move them to.', ['move_deals' => ['Choose where the deals go.']], [], ['stage_id' => $removed->ulid]);
                    }
                    Deal::query()->where('stage_id', $removed->id)->update(['stage_id' => $targetStage->id, 'stage_entered_at' => now()]);
                }
                $removed->delete();
            }
            foreach ($kept as $id => $position) {
                DealStage::query()->whereKey($id)->update(['position' => $position]);
            }
            $locked->forceFill(['lock_version' => $locked->lock_version + 1])->save();
        });
        Audit::record('pipelines.stages_changed', $record, ['stages' => array_column($data['stages'], 'name')]);

        return new JsonResponse(['data' => $this->present->pipeline($record->refresh()->load('stages'))]);
    }

    private function find(string $ulid): Pipeline
    {
        Pipelines::all();

        return Pipeline::query()->with('stages')->where('ulid', $ulid)->firstOrFail();
    }

    /** @param list<string> $taken */
    private function uniqueKey(string $name, array $taken): string
    {
        $base = Str::limit(Str::slug($name, '_'), 30, '') ?: 'stage';
        $key = $base;
        for ($i = 2; in_array($key, $taken, true); $i++) {
            $key = "{$base}_{$i}";
        }

        return $key;
    }

    private function tenantId(): int
    {
        return (int) app(Tenancy::class)->id();
    }
}
