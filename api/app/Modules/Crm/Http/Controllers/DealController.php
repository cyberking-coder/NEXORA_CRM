<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Actions\MoveDeal;
use App\Modules\Crm\Http\Presenters\CrmPresenter;
use App\Modules\Crm\Http\Requests\DealRequest;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\DealStage;
use App\Modules\Crm\Models\Document;
use App\Modules\Crm\Models\Pipeline;
use App\Modules\Crm\Support\CustomFields;
use App\Modules\Crm\Support\Listing;
use App\Modules\Crm\Support\Notifier;
use App\Modules\Crm\Support\People;
use App\Modules\Crm\Support\Pipelines;
use App\Modules\Crm\Support\Records;
use App\Modules\Crm\Support\Search;
use App\Modules\Crm\Support\Timeline;
use App\Modules\Identity\Contracts\Viewer;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Deals on configurable pipelines: the Kanban board, moves, forecast. */
final class DealController
{
    public const BOARD_PAGE = 50;

    private const SORTS = [
        'position' => 'deals.position',
        'created_at' => 'deals.created_at',
        'name' => 'deals.name',
        'value' => 'deals.value',
        'close_date' => 'deals.close_date',
    ];

    public function __construct(
        private readonly Records $records,
        private readonly CrmPresenter $present,
        private readonly People $people,
        private readonly Viewer $viewer,
        private readonly CustomFields $customFields,
    ) {}

    /**
     * The board (D-023): every stage with its count, total and weighted value over all matching
     * deals, and the first 50 cards. More cards come from index with filter[stage].
     */
    public function board(Request $request): JsonResponse
    {
        $pipeline = $this->pipeline($request->string('pipeline')->toString());
        $base = $this->filtered($request)->where('deals.pipeline_id', $pipeline->id);

        // select() replaces the deals.* column list the filtered query starts with.
        $totals = (clone $base)->reorder()->groupBy('deals.stage_id')
            ->select('deals.stage_id')->selectRaw('count(*) as n, coalesce(sum(deals.value), 0) as v')
            ->get()->keyBy(fn ($row) => (int) $row->getAttribute('stage_id'));

        $stages = [];
        $deals = collect();
        foreach ($pipeline->stages->sortBy('position') as $stage) {
            $cards = (clone $base)->with(['stage', 'pipeline', 'contact', 'company'])->where('deals.stage_id', $stage->id)
                ->orderBy('deals.position')->orderBy('deals.id')->limit(self::BOARD_PAGE)->get();
            $deals = $deals->merge($cards);
            $row = $totals->get($stage->id);
            $count = (int) ($row?->getAttribute('n') ?? 0);
            $value = (float) ($row?->getAttribute('v') ?? 0);
            $stages[] = $this->present->stage($stage) + [
                'count' => $count,
                'value' => CrmPresenter::money($value),
                'weighted_value' => CrmPresenter::money($value * $stage->probability / 100),
                'deals' => $cards,
                'has_more' => $count > $cards->count(),
            ];
        }
        $this->present->prime($deals->pluck('owner_id'));
        foreach ($stages as &$stage) {
            $stage['deals'] = $stage['deals']->map(fn (Deal $d) => $this->present->deal($d))->values();
        }

        return new JsonResponse(['data' => ['pipeline' => $this->present->pipeline($pipeline), 'stages' => $stages]]);
    }

    public function index(Request $request): JsonResponse
    {
        $query = $this->filtered($request)->with(['stage', 'pipeline', 'contact', 'company']);
        if ($request->filled('pipeline')) {
            $query->where('deals.pipeline_id', $this->pipeline($request->string('pipeline')->toString())->id);
        }
        [$items, $meta] = Listing::paginate($query, $request, self::SORTS);
        $this->present->prime($items->pluck('owner_id'));

        return new JsonResponse(['data' => $items->map(fn (Deal $d) => $this->present->deal($d))->values(), 'meta' => $meta]);
    }

    /** @return Builder<Deal> */
    public function filtered(Request $request): Builder
    {
        $query = $this->records->visible(Deal::class)->select('deals.*');
        if ($stages = Listing::filterValues($request, 'stage')) {
            $query->whereIn('deals.stage_id', DealStage::query()->whereIn('ulid', $stages)->pluck('id')->all() ?: [0]);
        }
        if ($kinds = Listing::filterValues($request, 'status')) {
            $query->whereIn('deals.stage_id', DealStage::query()->whereIn('kind', $kinds)->pluck('id')->all() ?: [0]);
        }
        if ($owners = Listing::filterValues($request, 'owner')) {
            $query->whereIn('deals.owner_id', array_map(fn (string $o) => $o === 'me' ? $this->viewer->id() : (int) $this->people->idOrFail($o, 'filter.owner'), $owners));
        }
        if ($priorities = Listing::filterValues($request, 'priority')) {
            $query->whereIn('deals.priority', $priorities);
        }
        if ($contacts = Listing::filterValues($request, 'contact')) {
            $query->whereIn('deals.contact_id', array_values($this->records->ids(Contact::class, $contacts)) ?: [0]);
        }
        if ($companies = Listing::filterValues($request, 'company')) {
            $query->whereIn('deals.company_id', array_values($this->records->ids(Company::class, $companies)) ?: [0]);
        }
        if ($from = $request->date('filter.close_from')) {
            $query->where('deals.close_date', '>=', $from->toDateString());
        }
        if ($to = $request->date('filter.close_to')) {
            $query->where('deals.close_date', '<=', $to->toDateString());
        }

        return Search::apply($query, $request->string('q')->toString(), ['name'], [], phone: false);
    }

    public function store(DealRequest $request, MoveDeal $moves): JsonResponse
    {
        $data = $request->validated();
        $pipelineId = (string) ($data['pipeline_id'] ?? '');
        if ($pipelineId === '' && ! empty($data['stage_id'])) {
            // A stage on its own names its pipeline.
            $pipelineId = (string) Pipelines::all()->first(fn (Pipeline $p) => $p->stages->contains('ulid', $data['stage_id']))?->ulid;
        }
        $pipeline = $this->pipeline($pipelineId);
        $stage = empty($data['stage_id'])
            ? $pipeline->stages->where('kind', 'open')->sortBy('position')->first()
            : $pipeline->stages->firstWhere('ulid', $data['stage_id']);
        if ($stage === null) {
            throw ValidationException::withMessages(['stage_id' => ['Choose a stage of this pipeline.']]);
        }
        if ($stage->kind === 'lost') {
            throw ValidationException::withMessages(['stage_id' => ['A new deal can’t start as Lost.']]);
        }
        $custom = $this->customFields->validate('deal', (array) ($data['custom_fields'] ?? []), true);
        $attributes = $this->attributes($data) + ['owner_id' => $this->viewer->id(), 'priority' => 'Medium', 'currency' => 'INR'];

        $deal = DB::transaction(function () use ($moves, $attributes, $pipeline, $stage, $custom): Deal {
            $deal = $moves->create($attributes + ['pipeline_id' => $pipeline->id, 'stage_id' => $stage->id]);
            $this->customFields->save($deal, $custom);
            Timeline::log('system', "Deal created: {$deal->name}", ['deal_id' => $deal->id, 'contact_id' => $deal->contact_id, 'company_id' => $deal->company_id]);

            return $deal;
        });

        return new JsonResponse(['data' => $this->detail($deal)], 201);
    }

    public function show(string $deal): JsonResponse
    {
        $record = $this->records->find(Deal::class, $deal);
        $activities = Activity::query()->with(['contact', 'lead', 'deal'])->where('deal_id', $record->id)->orderByDesc('occurred_at')->orderByDesc('id')->limit(25)->get();
        $documents = Document::query()->with('file')->where('documentable_type', 'deal')->where('documentable_id', $record->id)->latest()->get();
        $history = DB::table('deal_stage_history')->where('deal_id', $record->id)->orderBy('moved_at')->orderBy('id')->get();
        $stageNames = DealStage::withTrashed()->whereIn('id', $history->pluck('to_stage_id')->merge($history->pluck('from_stage_id'))->filter()->unique())->pluck('name', 'id');
        $this->present->prime(array_merge([$record->owner_id], $activities->pluck('actor_id')->all(), $history->pluck('actor_id')->all(), $documents->pluck('uploaded_by')->all()));

        return new JsonResponse(['data' => $this->detail($record) + [
            'activities' => $activities->map(fn (Activity $a) => $this->present->activity($a))->values(),
            'documents' => $documents->map(fn (Document $d) => $this->present->document($d))->values(),
            'stage_history' => $history->map(fn ($h) => [
                'from' => $h->from_stage_id === null ? null : ($stageNames[$h->from_stage_id] ?? null),
                'to' => $stageNames[$h->to_stage_id] ?? null,
                'actor' => $this->present->person($h->actor_id === null ? null : (int) $h->actor_id),
                'value' => CrmPresenter::money($h->value),
                'moved_at' => Carbon::parse($h->moved_at)->toIso8601String(),
            ])->values(),
        ]]);
    }

    public function update(DealRequest $request, string $deal): JsonResponse
    {
        $record = $this->records->find(Deal::class, $deal);
        $data = $request->validated();
        $custom = $this->customFields->validate('deal', (array) ($data['custom_fields'] ?? []), false);
        $attributes = $this->attributes($data);
        $previousOwner = $record->owner_id;
        DB::transaction(function () use ($record, $data, $attributes, $custom): void {
            $record->updateLocked((int) $data['lock_version'], $attributes);
            $this->customFields->save($record, $custom);
        });
        if ($record->owner_id !== $previousOwner) {
            Notifier::notify($record->owner_id, 'deal', "{$record->name} is now yours", "/pipeline?deal={$record->ulid}");
        }

        return new JsonResponse(['data' => $this->detail($record->refresh())]);
    }

    /** Drag on the board: new stage and the cards it landed between. */
    public function move(Request $request, string $deal, MoveDeal $moves): JsonResponse
    {
        $record = $this->records->find(Deal::class, $deal);
        $data = $request->validate([
            'stage_id' => ['required', 'string', 'size:26'],
            'after_id' => ['nullable', 'string', 'size:26'],
            'before_id' => ['nullable', 'string', 'size:26'],
            'value' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'close_date' => ['nullable', 'date_format:Y-m-d'],
            'lost_reason' => ['nullable', 'string', 'max:80'],
            'lost_note' => ['nullable', 'string', 'max:1000'],
        ]);
        $stage = DealStage::query()->where('pipeline_id', $record->pipeline_id)->where('ulid', $data['stage_id'])->first()
            ?? throw ValidationException::withMessages(['stage_id' => ['Choose a stage of this deal’s pipeline.']]);
        $after = empty($data['after_id']) ? null : Deal::query()->where('ulid', $data['after_id'])->first();
        $before = empty($data['before_id']) ? null : Deal::query()->where('ulid', $data['before_id'])->first();

        $moved = $moves->move($record, $stage, $after, $before, [
            'value' => isset($data['value']) ? (string) $data['value'] : null,
            'close_date' => $data['close_date'] ?? null,
            'lost_reason' => $data['lost_reason'] ?? null,
            'lost_note' => $data['lost_note'] ?? null,
        ]);

        return new JsonResponse(['data' => $this->detail($moved)]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:1000'], 'ids.*' => ['string', 'size:26']]);
        $deals = $this->records->visible(Deal::class)->whereIn('ulid', $data['ids'])->get();
        DB::transaction(fn () => $deals->each->delete());
        Audit::record('deals.deleted', null, ['count' => $deals->count(), 'ids' => $deals->pluck('ulid')->all()]);

        return new JsonResponse(['data' => ['deleted' => $deals->pluck('ulid')->values()]]);
    }

    public function restore(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:1000'], 'ids.*' => ['string', 'size:26']]);
        $deals = $this->records->visible(Deal::class)->onlyTrashed()->whereIn('ulid', $data['ids'])->get();
        DB::transaction(fn () => $deals->each->restore());

        return new JsonResponse(['data' => ['restored' => $deals->pluck('ulid')->values()]]);
    }

    /**
     * Forecast by expected close month (spec §8): open value, weighted by stage probability,
     * split by forecast category, plus what was won in each month.
     */
    public function forecast(Request $request): JsonResponse
    {
        $data = $request->validate(['pipeline' => ['nullable', 'string', 'max:80'], 'months' => ['nullable', 'integer', 'min:1', 'max:12']]);
        $pipeline = $this->pipeline((string) ($data['pipeline'] ?? ''));
        $months = (int) ($data['months'] ?? 6);
        $start = now('Asia/Kolkata')->startOfMonth();
        $end = $start->copy()->addMonths($months)->subSecond();

        $open = $this->records->visible(Deal::class)
            ->join('deal_stages', 'deal_stages.id', '=', 'deals.stage_id')
            ->where('deals.pipeline_id', $pipeline->id)->where('deal_stages.kind', 'open')
            ->whereBetween('deals.close_date', [$start->toDateString(), $end->toDateString()])
            ->groupByRaw("DATE_FORMAT(deals.close_date, '%Y-%m'), deals.forecast_category")
            ->selectRaw("DATE_FORMAT(deals.close_date, '%Y-%m') as month, deals.forecast_category as category, count(*) as n, sum(deals.value) as v, sum(deals.value * deal_stages.probability / 100) as w")
            ->get();
        $won = $this->records->visible(Deal::class)
            ->where('deals.pipeline_id', $pipeline->id)->whereNotNull('deals.won_at')
            ->whereBetween('deals.won_at', [$start->copy()->utc(), $end->copy()->utc()])
            ->groupByRaw("DATE_FORMAT(CONVERT_TZ(deals.won_at, '+00:00', '+05:30'), '%Y-%m')")
            ->selectRaw("DATE_FORMAT(CONVERT_TZ(deals.won_at, '+00:00', '+05:30'), '%Y-%m') as month, count(*) as n, sum(deals.value) as v")
            ->get()->keyBy('month');

        $rows = [];
        for ($m = $start->copy(); $m->lte($end); $m->addMonth()) {
            $key = $m->format('Y-m');
            $mine = $open->where('month', $key);
            $categories = [];
            foreach (['pipeline', 'best_case', 'commit'] as $c) {
                $categories[$c] = CrmPresenter::money((float) $mine->where('category', $c)->sum('v'));
            }
            $rows[] = [
                'month' => $key,
                'open_count' => (int) $mine->sum('n'),
                'open_value' => CrmPresenter::money((float) $mine->sum('v')),
                'weighted_value' => CrmPresenter::money((float) $mine->sum('w')),
                'by_category' => $categories,
                'won_count' => (int) ($won->get($key)?->getAttribute('n') ?? 0),
                'won_value' => CrmPresenter::money((float) ($won->get($key)?->getAttribute('v') ?? 0)),
            ];
        }

        return new JsonResponse(['data' => ['pipeline' => ['id' => $pipeline->ulid, 'name' => $pipeline->name], 'months' => $rows]]);
    }

    /** By public id or name ("Sales"); empty → the default pipeline. */
    private function pipeline(string $idOrName): Pipeline
    {
        $all = Pipelines::all();
        if ($idOrName === '') {
            return Pipelines::default();
        }

        return $all->first(fn (Pipeline $p) => $p->ulid === $idOrName || strcasecmp($p->name, $idOrName) === 0)
            ?? throw ValidationException::withMessages(['pipeline' => ['Choose a pipeline that exists.']]);
    }

    /** @return array<string, mixed> */
    private function detail(Deal $deal): array
    {
        $deal->loadMissing(['stage', 'pipeline', 'contact', 'company']);

        return $this->present->deal($deal) + ['custom_fields' => $this->customFields->values($deal)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $attributes = array_intersect_key($data, array_flip(['name', 'priority', 'close_date', 'forecast_category']));
        if (array_key_exists('value', $data)) {
            $attributes['value'] = (string) $data['value'];
        }
        if (array_key_exists('contact_id', $data)) {
            $attributes['contact_id'] = $this->records->idOrFail(Contact::class, $data['contact_id'], 'contact_id');
            if ($attributes['contact_id'] !== null && ! array_key_exists('company_id', $data)) {
                $attributes['company_id'] = Contact::query()->whereKey($attributes['contact_id'])->value('company_id');
            }
        }
        if (array_key_exists('company_id', $data)) {
            $attributes['company_id'] = $this->records->idOrFail(Company::class, $data['company_id'], 'company_id');
        }
        if (array_key_exists('owner_id', $data)) {
            $attributes['owner_id'] = $this->people->idOrFail($data['owner_id'], 'owner_id') ?? $this->viewer->id();
        }

        return $attributes;
    }
}
