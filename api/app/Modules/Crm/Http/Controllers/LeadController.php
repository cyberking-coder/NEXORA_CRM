<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Actions\AssignLead;
use App\Modules\Crm\Actions\ConvertLead;
use App\Modules\Crm\Actions\FindDuplicates;
use App\Modules\Crm\Actions\MergeRecords;
use App\Modules\Crm\Actions\ScoreLead;
use App\Modules\Crm\Http\Presenters\CrmPresenter;
use App\Modules\Crm\Http\Requests\LeadRequest;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\DealStage;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Pipeline;
use App\Modules\Crm\Support\CustomFields;
use App\Modules\Crm\Support\Listing;
use App\Modules\Crm\Support\Notifier;
use App\Modules\Crm\Support\People;
use App\Modules\Crm\Support\Phone;
use App\Modules\Crm\Support\Pipelines;
use App\Modules\Crm\Support\Records;
use App\Modules\Crm\Support\Search;
use App\Modules\Crm\Support\Timeline;
use App\Modules\Identity\Contracts\Viewer;
use App\Modules\Tenancy\Support\PlanLimits;
use App\Modules\Tenancy\Support\Tenancy;
use App\Support\Audit\Audit;
use App\Support\Http\ProblemException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Leads (D-022): capture, qualify, assign, score, de-duplicate, convert. */
final class LeadController
{
    private const SORTS = [
        'created_at' => 'leads.created_at',
        'name' => 'leads.name',
        'score' => 'leads.score',
        'status' => 'leads.status',
        'source' => 'leads.source',
        'last_activity_at' => 'leads.last_activity_at',
    ];

    public function __construct(
        private readonly Records $records,
        private readonly CrmPresenter $present,
        private readonly People $people,
        private readonly Viewer $viewer,
        private readonly CustomFields $customFields,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = $this->filtered($request)->with(['tags', 'convertedContact', 'convertedDeal']);
        [$items, $meta] = Listing::paginate($query, $request, self::SORTS);
        $this->present->prime($items->pluck('owner_id'));

        return new JsonResponse(['data' => $items->map(fn (Lead $l) => $this->present->lead($l))->values(), 'meta' => $meta]);
    }

    /** @return Builder<Lead> */
    public function filtered(Request $request): Builder
    {
        $query = $this->records->visible(Lead::class)->whereNull('merged_into_id');
        if ($statuses = Listing::filterValues($request, 'status')) {
            $query->whereIn('status', $statuses);
        } elseif (! $request->boolean('filter.include_converted')) {
            $query->where('status', '!=', 'Converted');
        }
        if ($sources = Listing::filterValues($request, 'source')) {
            $query->whereIn('source', $sources);
        }
        if ($bands = Listing::filterValues($request, 'score_band')) {
            $query->whereIn('score_band', $bands);
        }
        if ($owners = Listing::filterValues($request, 'owner')) {
            $ids = array_map(fn (string $o) => $o === 'me' ? $this->viewer->id() : ($o === 'none' ? 0 : $this->people->idOrFail($o, 'filter.owner')), $owners);
            $query->where(fn (Builder $q) => $q->whereIn('owner_id', $ids)->when(in_array(0, $ids, true), fn (Builder $q) => $q->orWhereNull('owner_id')));
        }
        if ($tags = Listing::filterValues($request, 'tag')) {
            $query->whereHas('tags', fn ($q) => $q->whereIn('name', $tags));
        }
        if ($campaign = $request->input('filter.campaign')) {
            $query->where('campaign', (string) $campaign);
        }
        if ($from = $request->date('filter.created_from')) {
            $query->where('created_at', '>=', $from->startOfDay());
        }
        if ($to = $request->date('filter.created_to')) {
            $query->where('created_at', '<=', $to->endOfDay());
        }

        return Search::apply($query, $request->string('q')->toString(), ['name', 'company_name']);
    }

    public function store(LeadRequest $request, FindDuplicates $duplicates, AssignLead $assign, ScoreLead $score, PlanLimits $limits, Tenancy $tenancy): JsonResponse
    {
        $data = $request->validated();
        $attributes = $this->attributes($data);
        $custom = $this->customFields->validate('lead', (array) ($data['custom_fields'] ?? []), true);

        $found = $duplicates->find($attributes['email'] ?? null, $attributes['phone'] ?? null, trim($data['first_name'].' '.($data['last_name'] ?? '')), $attributes['company_name'] ?? null);
        $duplicates->refuseExact($found, $request->boolean('allow_duplicate'));
        $limits->assertWithin($tenancy->require(), 'contacts');

        $lead = DB::transaction(function () use ($attributes, $data, $custom, $assign, $score): Lead {
            $lead = Lead::query()->create($attributes + ['status' => 'New', 'lifecycle' => 'Lead']);
            $lead->syncTagNames($data['tags'] ?? []);
            $this->customFields->save($lead, $custom);
            Timeline::log('system', 'Lead created', ['lead_id' => $lead->id], null, ['source' => $lead->source]);
            // Rules first; with no matching rule the person who added it owns it.
            if ($lead->owner_id === null && $assign->assign($lead) === null) {
                $lead->forceFill(['owner_id' => $this->viewer->id(), 'assigned_at' => now()])->save();
            }
            $score->apply($lead->refresh());

            return $lead->refresh();
        });

        return new JsonResponse(['data' => $this->detail($lead), 'meta' => ['similar' => $found['similar']]], 201);
    }

    public function show(string $lead): JsonResponse
    {
        return new JsonResponse(['data' => $this->detail($this->records->find(Lead::class, $lead))]);
    }

    public function update(LeadRequest $request, string $lead, FindDuplicates $duplicates, ScoreLead $score): JsonResponse
    {
        $record = $this->records->find(Lead::class, $lead);
        if ($record->isConverted()) {
            throw new ProblemException(409, 'lead.converted', 'This lead was converted and can’t be changed.', 'Open the contact it became instead.');
        }
        $data = $request->validated();
        $attributes = $this->attributes($data);
        $custom = $this->customFields->validate('lead', (array) ($data['custom_fields'] ?? []), false);

        if (array_key_exists('email', $attributes) || array_key_exists('phone', $attributes)) {
            $found = $duplicates->find(
                array_key_exists('email', $attributes) ? $attributes['email'] : null,
                array_key_exists('phone', $attributes) ? $attributes['phone'] : null,
                except: ['type' => 'lead', 'id' => $record->id],
            );
            $duplicates->refuseExact($found, $request->boolean('allow_duplicate'));
        }

        $before = $record->owner_id;
        DB::transaction(function () use ($record, $data, $attributes, $custom, $score): void {
            $record->updateLocked((int) $data['lock_version'], $attributes);
            if (array_key_exists('tags', $data)) {
                $record->syncTagNames($data['tags']);
            }
            $this->customFields->save($record, $custom);
            if (isset($attributes['status']) && $record->wasChanged('status')) {
                Timeline::log('change', "Status changed to {$record->status}", ['lead_id' => $record->id], $record->unqualified_reason);
            }
            $score->apply($record);
        });
        if ($record->owner_id !== $before && $record->owner_id !== null) {
            $record->forceFill(['assigned_at' => now(), 'first_contacted_at' => $record->first_contacted_at])->save();
            Notifier::notify($record->owner_id, 'lead', "{$record->name} was assigned to you", "/leads/{$record->ulid}");
        }

        return new JsonResponse(['data' => $this->detail($record->refresh())]);
    }

    /** Soft-delete several leads; Undo restores them for 30 days (D-005). */
    public function destroy(Request $request): JsonResponse
    {
        $ids = $this->idsFrom($request);
        $leads = $this->records->visible(Lead::class)->whereIn('id', $ids)->get();
        DB::transaction(fn () => $leads->each->delete());
        Audit::record('leads.deleted', null, ['count' => $leads->count(), 'ids' => $leads->pluck('ulid')->all()]);

        return new JsonResponse(['data' => ['deleted' => $leads->pluck('ulid')->values()]]);
    }

    public function restore(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:1000'], 'ids.*' => ['string', 'size:26']]);
        $leads = $this->records->visible(Lead::class)->onlyTrashed()->whereIn('ulid', $data['ids'])->get();
        DB::transaction(fn () => $leads->each->restore());

        return new JsonResponse(['data' => ['restored' => $leads->pluck('ulid')->values()]]);
    }

    /** "Is this person already here?" while typing in the create form. */
    public function duplicates(Request $request, FindDuplicates $duplicates): JsonResponse
    {
        $data = $request->validate([
            'email' => ['nullable', 'string', 'max:191'],
            'phone' => ['nullable', 'string', 'max:30'],
            'name' => ['nullable', 'string', 'max:160'],
            'company_name' => ['nullable', 'string', 'max:160'],
        ]);

        return new JsonResponse(['data' => $duplicates->find(
            $data['email'] ?? null,
            Phone::normalise($data['phone'] ?? null),
            $data['name'] ?? null,
            $data['company_name'] ?? null,
        )]);
    }

    public function convert(Request $request, string $lead, ConvertLead $convert): JsonResponse
    {
        $record = $this->records->find(Lead::class, $lead);
        $data = $request->validate([
            'company_id' => ['nullable', 'string', 'size:26'],
            'new_company' => ['nullable', 'string', 'max:160'],
            'contact_id' => ['nullable', 'string', 'size:26'],
            'deal' => ['nullable', 'array'],
            'deal.name' => ['required_with:deal', 'string', 'max:160'],
            'deal.value' => ['required_with:deal', 'numeric', 'min:0', 'max:9999999999999'],
            'deal.pipeline_id' => ['nullable', 'string', 'size:26'],
            'deal.stage_id' => ['nullable', 'string', 'size:26'],
            'deal.close_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        if (! empty($data['company_id']) && ! empty($data['new_company'])) {
            throw ValidationException::withMessages(['new_company' => ['Link an existing company or create a new one, not both.']]);
        }

        $deal = null;
        if (! empty($data['deal'])) {
            if (! $this->viewer->can('deals.create')) {
                throw new ProblemException(403, 'auth.forbidden', 'You don’t have permission to create deals.');
            }
            $pipeline = empty($data['deal']['pipeline_id'])
                ? Pipelines::default()
                : Pipeline::query()->where('ulid', $data['deal']['pipeline_id'])->first() ?? throw ValidationException::withMessages(['deal.pipeline_id' => ['Choose a pipeline.']]);
            $stage = empty($data['deal']['stage_id'])
                ? $pipeline->stages()->where('kind', 'open')->orderBy('position')->first()
                : DealStage::query()->where('pipeline_id', $pipeline->id)->where('ulid', $data['deal']['stage_id'])->first();
            if ($stage === null) {
                throw ValidationException::withMessages(['deal.stage_id' => ['Choose a stage of that pipeline.']]);
            }
            $deal = ['name' => $data['deal']['name'], 'value' => (string) $data['deal']['value'], 'pipeline_id' => $pipeline->id, 'stage_id' => $stage->id, 'close_date' => $data['deal']['close_date'] ?? null];
        }

        $result = $convert->convert($record, [
            'company' => empty($data['company_id']) ? null : $this->records->find(Company::class, $data['company_id']),
            'new_company' => $data['new_company'] ?? null,
            'contact' => empty($data['contact_id']) ? null : $this->records->find(Contact::class, $data['contact_id']),
            'deal' => $deal,
        ]);

        return new JsonResponse(['data' => [
            'lead' => $this->detail($record->refresh()),
            'contact_id' => $result['contact']->ulid,
            'company_id' => $result['company']?->ulid,
            'deal_id' => $result['deal']?->ulid,
        ]]);
    }

    public function merge(Request $request, string $lead, MergeRecords $merge): JsonResponse
    {
        $primary = $this->records->find(Lead::class, $lead);
        $data = $request->validate(['duplicate_id' => ['required', 'string', 'size:26']]);
        $duplicate = $this->records->find(Lead::class, $data['duplicate_id']);

        return new JsonResponse(['data' => $this->detail($merge->leads($primary, $duplicate))]);
    }

    /** @return array<string, mixed> */
    private function detail(Lead $lead): array
    {
        $lead->loadMissing(['tags', 'convertedContact', 'convertedDeal']);

        return $this->present->lead($lead) + ['custom_fields' => $this->customFields->values($lead)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $attributes = array_intersect_key($data, array_flip(['first_name', 'last_name', 'email', 'company_name', 'job_title', 'city', 'state', 'source', 'campaign', 'status', 'unqualified_reason']));
        if (array_key_exists('email', $attributes) && $attributes['email'] !== null) {
            $attributes['email'] = mb_strtolower(trim((string) $attributes['email']));
        }
        if (array_key_exists('phone', $data)) {
            $attributes['phone'] = $this->phone($data['phone']);
        }
        if (isset($data['utm'])) {
            foreach (['source', 'medium', 'campaign', 'term', 'content'] as $k) {
                if (array_key_exists($k, $data['utm'])) {
                    $attributes["utm_{$k}"] = $data['utm'][$k];
                }
            }
        }
        if (array_key_exists('owner_id', $data)) {
            $attributes['owner_id'] = $this->people->idOrFail($data['owner_id'], 'owner_id');
        }
        if (($attributes['status'] ?? null) !== null && $attributes['status'] !== 'Unqualified') {
            $attributes['unqualified_reason'] = null;
        }

        return $attributes;
    }

    private function phone(mixed $raw): ?string
    {
        if ($raw === null || trim((string) $raw) === '') {
            return null;
        }

        return Phone::normalise((string) $raw) ?? throw ValidationException::withMessages(['phone' => ['Enter a valid phone number, for example +91 98765 43210.']]);
    }

    /** @return list<int> */
    private function idsFrom(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:1000'], 'ids.*' => ['string', 'size:26']]);

        return array_values($this->records->ids(Lead::class, $data['ids']));
    }
}
