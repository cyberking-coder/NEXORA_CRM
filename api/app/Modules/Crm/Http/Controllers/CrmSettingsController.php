<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Actions\ScoreLead;
use App\Modules\Crm\Http\Presenters\CrmPresenter;
use App\Modules\Crm\Models\AssignmentRule;
use App\Modules\Crm\Models\CrmSettings;
use App\Modules\Crm\Models\CustomFieldDefinition;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\SavedView;
use App\Modules\Crm\Models\ScoringRule;
use App\Modules\Crm\Models\Tag;
use App\Modules\Crm\Support\People;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\Viewer;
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

/**
 * Settings → CRM: duplicate and scoring thresholds, lead assignment and scoring rules,
 * custom fields, tags, monthly targets (crm.configure), and each member's saved views.
 */
final class CrmSettingsController
{
    public function __construct(
        private readonly Viewer $viewer,
        private readonly People $people,
        private readonly Members $members,
        private readonly Tenancy $tenancy,
    ) {}

    // ── General ─────────────────────────────────────────────────────────────────────────

    public function show(): JsonResponse
    {
        $settings = CrmSettings::current();

        return new JsonResponse(['data' => $this->settings($settings)]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lock_version' => ['required', 'integer'],
            'duplicates.on_exact' => ['sometimes', Rule::in(['block', 'warn'])],
            'scoring.hot' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'scoring.warm' => ['sometimes', 'integer', 'min:0', 'max:1000', 'lt:scoring.hot'],
            'scoring.decay_points' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'scoring.decay_days' => ['sometimes', 'integer', 'min:1', 'max:90'],
        ]);
        $settings = CrmSettings::current();
        $merged = array_replace_recursive(array_replace_recursive(CrmSettings::DEFAULTS, $settings->settings), array_intersect_key($data, array_flip(['duplicates', 'scoring'])));
        if ($merged['scoring']['warm'] >= $merged['scoring']['hot']) {
            throw ValidationException::withMessages(['scoring.warm' => ['Warm must be below Hot.']]);
        }
        $settings->updateLocked((int) $data['lock_version'], ['settings' => $merged]);
        Audit::record('crm.settings_changed', $settings, ['settings' => $merged]);

        return new JsonResponse(['data' => $this->settings($settings->refresh())]);
    }

    // ── Assignment rules (D-022) ────────────────────────────────────────────────────────

    public function assignmentRules(): JsonResponse
    {
        $rules = AssignmentRule::query()->orderBy('position')->orderBy('id')->get();

        return new JsonResponse(['data' => $rules->map(fn (AssignmentRule $r) => $this->rule($r))->values()]);
    }

    public function saveAssignmentRule(Request $request, ?string $rule = null): JsonResponse
    {
        $record = $rule === null ? null : AssignmentRule::query()->where('ulid', $rule)->firstOrFail();
        $data = $request->validate([
            'lock_version' => [$record === null ? 'prohibited' : 'required', 'integer'],
            'name' => ['required', 'string', 'max:80'],
            'active' => ['sometimes', 'boolean'],
            'position' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'conditions' => ['nullable', 'array:sources,states,cities,campaigns'],
            'conditions.sources' => ['nullable', 'array'],
            'conditions.sources.*' => [Rule::in(Lead::SOURCES)],
            'conditions.states' => ['nullable', 'array'],
            'conditions.states.*' => ['string', 'max:80'],
            'conditions.cities' => ['nullable', 'array'],
            'conditions.cities.*' => ['string', 'max:80'],
            'conditions.campaigns' => ['nullable', 'array'],
            'conditions.campaigns.*' => ['string', 'max:160'],
            'strategy' => ['required', Rule::in(AssignmentRule::STRATEGIES)],
            'user_ids' => ['required', 'array', 'min:1', 'max:100'],
            'user_ids.*' => ['string', 'size:26', 'distinct'],
            'working_hours' => ['nullable', 'array:days,start,end'],
            'working_hours.days' => ['required_with:working_hours', 'array', 'min:1'],
            'working_hours.days.*' => ['integer', 'between:1,7'],
            'working_hours.start' => ['required_with:working_hours', 'date_format:H:i'],
            'working_hours.end' => ['required_with:working_hours', 'date_format:H:i', 'after:working_hours.start'],
            'reassign_after_minutes' => ['nullable', 'integer', 'min:5', 'max:10080'],
        ]);
        if ($data['strategy'] === 'user' && count($data['user_ids']) !== 1) {
            throw ValidationException::withMessages(['user_ids' => ['Choose one person for “Always assign to”.']]);
        }
        $attributes = [
            'name' => $data['name'],
            'active' => $data['active'] ?? true,
            'position' => $data['position'] ?? ($record->position ?? (int) AssignmentRule::query()->max('position') + 1),
            'conditions' => array_filter($data['conditions'] ?? []) ?: null,
            'strategy' => $data['strategy'],
            'user_ids' => array_map(fn (string $u) => (int) $this->people->idOrFail($u, 'user_ids'), $data['user_ids']),
            'working_hours' => $data['working_hours'] ?? null,
            'reassign_after_minutes' => $data['reassign_after_minutes'] ?? null,
        ];
        if ($record === null) {
            $record = AssignmentRule::query()->create($attributes);
        } else {
            $record->updateLocked((int) $data['lock_version'], $attributes);
        }
        Audit::record('crm.assignment_rule_saved', $record);

        return new JsonResponse(['data' => $this->rule($record->refresh())], $rule === null ? 201 : 200);
    }

    public function deleteAssignmentRule(string $rule): Response
    {
        $record = AssignmentRule::query()->where('ulid', $rule)->firstOrFail();
        $record->delete();
        Audit::record('crm.assignment_rule_deleted', $record);

        return response()->noContent();
    }

    // ── Scoring rules ───────────────────────────────────────────────────────────────────

    public function scoringRules(): JsonResponse
    {
        return new JsonResponse(['data' => ScoringRule::query()->orderBy('id')->get()->map(fn (ScoringRule $r) => [
            'id' => $r->ulid, 'name' => $r->name, 'active' => $r->active, 'field' => $r->field, 'operator' => $r->operator,
            'value' => $r->value, 'points' => $r->points, 'lock_version' => $r->lock_version,
        ])->values(), 'meta' => ['fields' => ScoringRule::FIELDS, 'operators' => ScoringRule::OPERATORS]]);
    }

    public function saveScoringRule(Request $request, ?string $rule = null): JsonResponse
    {
        $record = $rule === null ? null : ScoringRule::query()->where('ulid', $rule)->firstOrFail();
        $data = $request->validate([
            'lock_version' => [$record === null ? 'prohibited' : 'required', 'integer'],
            'name' => ['required', 'string', 'max:80'],
            'active' => ['sometimes', 'boolean'],
            'field' => ['required', Rule::in(ScoringRule::FIELDS)],
            'operator' => ['required', Rule::in(ScoringRule::OPERATORS)],
            'value' => ['nullable', 'string', 'max:160'],
            'points' => ['required', 'integer', 'between:-100,100', 'not_in:0'],
        ]);
        $attributes = array_intersect_key($data, array_flip(['name', 'active', 'field', 'operator', 'value', 'points']));
        if ($record === null) {
            if (ScoringRule::query()->count() >= 50) {
                throw new ProblemException(422, 'scoring.limit', 'A business can have up to 50 scoring rules.');
            }
            $record = ScoringRule::query()->create($attributes + ['active' => true]);
        } else {
            $record->updateLocked((int) $data['lock_version'], $attributes);
        }
        Audit::record('crm.scoring_rule_saved', $record);

        return new JsonResponse(['data' => ['id' => $record->ulid, 'name' => $record->name, 'active' => $record->active, 'field' => $record->field, 'operator' => $record->operator, 'value' => $record->value, 'points' => $record->points, 'lock_version' => $record->refresh()->lock_version]], $rule === null ? 201 : 200);
    }

    public function deleteScoringRule(string $rule): Response
    {
        ScoringRule::query()->where('ulid', $rule)->firstOrFail()->delete();

        return response()->noContent();
    }

    /** Re-score every open lead now (also runs nightly). */
    public function rescore(ScoreLead $score): JsonResponse
    {
        $count = 0;
        Lead::query()->where('status', '!=', 'Converted')->chunkById(500, function ($leads) use ($score, &$count): void {
            foreach ($leads as $lead) {
                $score->apply($lead);
                $count++;
            }
        });

        return new JsonResponse(['data' => ['rescored' => $count]]);
    }

    // ── Custom fields ───────────────────────────────────────────────────────────────────

    public function customFields(Request $request): JsonResponse
    {
        $query = CustomFieldDefinition::query()->orderBy('entity')->orderBy('position');
        if ($request->filled('entity')) {
            $query->where('entity', (string) $request->input('entity'));
        }

        return new JsonResponse(['data' => $query->get()->map(fn (CustomFieldDefinition $d) => $this->field($d))->values()]);
    }

    public function saveCustomField(Request $request, ?string $field = null): JsonResponse
    {
        $record = $field === null ? null : CustomFieldDefinition::query()->where('ulid', $field)->firstOrFail();
        $data = $request->validate([
            'lock_version' => [$record === null ? 'prohibited' : 'required', 'integer'],
            'entity' => [$record === null ? 'required' : 'prohibited', Rule::in(CustomFieldDefinition::ENTITIES)],
            'label' => ['required', 'string', 'max:80'],
            'type' => [$record === null ? 'required' : 'prohibited', Rule::in(CustomFieldDefinition::TYPES)],
            'options' => ['required_if:type,select,multiselect', 'nullable', 'array', 'max:100'],
            'options.*' => ['string', 'max:80', 'distinct'],
            'required' => ['sometimes', 'boolean'],
            'position' => ['sometimes', 'integer', 'min:0', 'max:1000'],
        ]);
        if ($record === null) {
            if (CustomFieldDefinition::query()->where('entity', $data['entity'])->count() >= CustomFieldDefinition::MAX_PER_ENTITY) {
                throw new ProblemException(422, 'custom_fields.limit', 'Up to 50 custom fields per record type.');
            }
            $key = Str::limit(Str::slug($data['label'], '_'), 36, '') ?: 'field';
            $base = $key;
            for ($i = 2; CustomFieldDefinition::withTrashed()->where('entity', $data['entity'])->where('key', $key)->exists(); $i++) {
                $key = "{$base}_{$i}";
            }
            $record = CustomFieldDefinition::query()->create([
                'entity' => $data['entity'], 'key' => $key, 'label' => $data['label'], 'type' => $data['type'],
                'options' => $data['options'] ?? null, 'required' => $data['required'] ?? false,
                'position' => $data['position'] ?? (int) CustomFieldDefinition::query()->where('entity', $data['entity'])->max('position') + 1,
            ]);
        } else {
            $record->updateLocked((int) $data['lock_version'], array_intersect_key($data, array_flip(['label', 'options', 'required', 'position'])));
        }
        Audit::record('crm.custom_field_saved', $record);

        return new JsonResponse(['data' => $this->field($record->refresh())], $field === null ? 201 : 200);
    }

    public function deleteCustomField(string $field): Response
    {
        $record = CustomFieldDefinition::query()->where('ulid', $field)->firstOrFail();
        DB::transaction(function () use ($record): void {
            DB::table('custom_field_values')->where('definition_id', $record->id)->delete();
            $record->delete();
        });
        Audit::record('crm.custom_field_deleted', $record);

        return response()->noContent();
    }

    // ── Tags ────────────────────────────────────────────────────────────────────────────

    public function tags(): JsonResponse
    {
        $tags = Tag::query()->orderBy('name')->get()->map(fn (Tag $t) => [
            'name' => $t->name,
            'count' => DB::table('taggables')->where('tag_id', $t->id)->count(),
        ]);

        return new JsonResponse(['data' => $tags->values()]);
    }

    // ── Monthly sales targets (dashboard "Team") ────────────────────────────────────────

    public function targets(Request $request): JsonResponse
    {
        $month = $this->month($request->input('month'));
        $rows = DB::table('sales_targets')->where('tenant_id', $this->tenancy->id())->where('period_start', $month)->pluck('amount', 'user_id');
        $out = [];
        foreach ($this->members->active() as $m) {
            $out[] = ['member' => ['id' => $m['id'], 'name' => $m['name']], 'role' => $m['role'], 'amount' => CrmPresenter::money($rows[$m['internal_id']] ?? 0)];
        }

        return new JsonResponse(['data' => ['month' => $month, 'targets' => $out]]);
    }

    public function saveTargets(Request $request): JsonResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'targets' => ['required', 'array', 'max:500'],
            'targets.*.member_id' => ['required', 'string', 'size:26'],
            'targets.*.amount' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
        ]);
        $month = $this->month($data['month']);
        $tenantId = $this->tenancy->id();
        DB::transaction(function () use ($data, $month, $tenantId): void {
            foreach ($data['targets'] as $i => $row) {
                $userId = $this->people->idOrFail($row['member_id'], "targets.{$i}.member_id");
                DB::table('sales_targets')->updateOrInsert(
                    ['tenant_id' => $tenantId, 'user_id' => $userId, 'period_start' => $month],
                    ['amount' => $row['amount'], 'updated_at' => now(), 'created_at' => now()],
                );
            }
        });
        Audit::record('crm.targets_saved', null, ['month' => $month]);

        return $this->targets(new Request(['month' => substr($month, 0, 7)]));
    }

    // ── Saved views (each member's own; shared ones visible to all) ─────────────────────

    public function views(Request $request): JsonResponse
    {
        $data = $request->validate(['entity' => ['required', Rule::in(['lead', 'contact', 'company', 'deal', 'ticket', 'task'])]]);
        $views = SavedView::query()->where('entity', $data['entity'])
            ->where(fn ($q) => $q->where('user_id', $this->viewer->id())->orWhere('shared', true))
            ->orderBy('name')->get();

        return new JsonResponse(['data' => $views->map(fn (SavedView $v) => $this->view($v))->values()]);
    }

    public function saveView(Request $request, ?string $view = null): JsonResponse
    {
        $record = $view === null ? null : SavedView::query()->where('ulid', $view)->where('user_id', $this->viewer->id())->firstOrFail();
        $data = $request->validate([
            'entity' => [$record === null ? 'required' : 'prohibited', Rule::in(['lead', 'contact', 'company', 'deal', 'ticket', 'task'])],
            'name' => ['required', 'string', 'max:80'],
            'query' => ['required', 'array'],
            'query.filter' => ['nullable', 'array'],
            'query.q' => ['nullable', 'string', 'max:100'],
            'query.sort' => ['nullable', 'string', 'max:40'],
            'query.columns' => ['nullable', 'array', 'max:30'],
            'query.columns.*' => ['string', 'max:40'],
            'shared' => ['sometimes', 'boolean'],
        ]);
        if (! empty($data['shared']) && ! $this->viewer->can('crm.configure')) {
            throw new ProblemException(403, 'auth.forbidden', 'Only managers can share views with everyone.');
        }
        $attributes = ['name' => $data['name'], 'query' => $data['query'], 'shared' => $data['shared'] ?? false];
        if ($record === null) {
            $record = SavedView::query()->create($attributes + ['entity' => $data['entity'], 'user_id' => $this->viewer->id()]);
        } else {
            $record->forceFill($attributes)->save();
        }

        return new JsonResponse(['data' => $this->view($record)], $view === null ? 201 : 200);
    }

    public function deleteView(string $view): Response
    {
        SavedView::query()->where('ulid', $view)->where('user_id', $this->viewer->id())->firstOrFail()->delete();

        return response()->noContent();
    }

    // ── Shapes ──────────────────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function settings(CrmSettings $s): array
    {
        return [
            'duplicates' => ['on_exact' => $s->get('duplicates.on_exact')],
            'scoring' => $s->get('scoring'),
            'lock_version' => $s->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    private function rule(AssignmentRule $r): array
    {
        $people = $this->members->describe($r->user_ids);

        return [
            'id' => $r->ulid,
            'name' => $r->name,
            'active' => $r->active,
            'position' => $r->position,
            'conditions' => $r->conditions ?? (object) [],
            'strategy' => $r->strategy,
            'users' => array_values(array_map(static fn (array $p) => ['id' => $p['id'], 'name' => $p['name']], array_intersect_key($people, array_flip($r->user_ids)))),
            'working_hours' => $r->working_hours,
            'reassign_after_minutes' => $r->reassign_after_minutes,
            'lock_version' => $r->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    private function field(CustomFieldDefinition $d): array
    {
        return ['id' => $d->ulid, 'entity' => $d->entity, 'key' => $d->key, 'label' => $d->label, 'type' => $d->type, 'options' => $d->options, 'required' => $d->required, 'position' => $d->position, 'lock_version' => $d->lock_version];
    }

    /** @return array<string, mixed> */
    private function view(SavedView $v): array
    {
        return ['id' => $v->ulid, 'entity' => $v->entity, 'name' => $v->name, 'query' => $v->query, 'shared' => $v->shared, 'mine' => $v->user_id === $this->viewer->id()];
    }

    private function month(mixed $value): string
    {
        $value = is_string($value) && preg_match('/^\d{4}-\d{2}$/', $value) === 1 ? $value : now('Asia/Kolkata')->format('Y-m');

        return $value.'-01';
    }
}
