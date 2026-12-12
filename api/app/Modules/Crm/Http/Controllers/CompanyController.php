<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Http\Presenters\CrmPresenter;
use App\Modules\Crm\Http\Requests\CompanyRequest;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\Document;
use App\Modules\Crm\Support\CustomFields;
use App\Modules\Crm\Support\Listing;
use App\Modules\Crm\Support\People;
use App\Modules\Crm\Support\Phone;
use App\Modules\Crm\Support\Records;
use App\Modules\Crm\Support\Search;
use App\Modules\Crm\Support\Timeline;
use App\Modules\Identity\Contracts\Viewer;
use App\Support\Audit\Audit;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Companies (accounts): who the contacts work for, with their deals and value. */
final class CompanyController
{
    private const SORTS = [
        'created_at' => 'companies.created_at',
        'name' => 'companies.name',
        'city' => 'companies.city',
        'industry' => 'companies.industry',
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
        [$items, $meta] = Listing::paginate($this->withFigures($this->filtered($request), $request)->with('tags'), $request, self::SORTS + self::statSorts(), 'name');
        $stats = $this->stats($items);
        $this->present->prime($items->pluck('owner_id'));

        return new JsonResponse(['data' => $items->map(fn (Company $c) => $this->present->company($c, $stats[$c->id] ?? []))->values(), 'meta' => $meta]);
    }

    /**
     * Sorting by the figures the Companies table shows. The figure comes from one grouped
     * subquery joined as `figures` (see withFigures): a correlated subquery per company took
     * seconds at load-test scale, the grouped join tens of milliseconds.
     *
     * @return array<string, Expression>
     */
    private static function statSorts(): array
    {
        $figure = DB::raw('coalesce(figures.figure, 0)');

        return ['contacts' => $figure, 'open_deals' => $figure, 'pipeline_value' => $figure];
    }

    /**
     * Joins the figure a stat sort needs, counted per company within this business (the
     * models' tenant and soft-delete scopes apply).
     *
     * @param  Builder<Company>  $query
     * @return Builder<Company>
     */
    private function withFigures(Builder $query, Request $request): Builder
    {
        $open = fn () => Deal::query()->join('deal_stages', 'deal_stages.id', '=', 'deals.stage_id')
            ->where('deal_stages.kind', 'open')->whereNotNull('deals.company_id')->groupBy('deals.company_id');
        $figures = match (ltrim((string) $request->query('sort', ''), '-')) {
            'contacts' => Contact::query()->whereNotNull('company_id')->groupBy('company_id')->selectRaw('company_id, count(*) as figure'),
            'open_deals' => $open()->selectRaw('deals.company_id, count(*) as figure'),
            'pipeline_value' => $open()->selectRaw('deals.company_id, sum(deals.value) as figure'),
            default => null,
        };

        return $figures === null ? $query : $query->leftJoinSub($figures, 'figures', 'figures.company_id', '=', 'companies.id')->select('companies.*');
    }

    /** @return Builder<Company> */
    public function filtered(Request $request): Builder
    {
        $query = $this->records->visible(Company::class);
        // One company by id, for links such as "Showing Acme" from a contact.
        if ($ids = Listing::filterValues($request, 'id')) {
            $query->whereIn('ulid', $ids);
        }
        foreach (['industry', 'city', 'state', 'size'] as $field) {
            if ($values = Listing::filterValues($request, $field)) {
                $query->whereIn($field, $values);
            }
        }
        if ($owners = Listing::filterValues($request, 'owner')) {
            $query->whereIn('owner_id', array_map(fn (string $o) => $o === 'me' ? $this->viewer->id() : (int) $this->people->idOrFail($o, 'filter.owner'), $owners));
        }
        if ($tags = Listing::filterValues($request, 'tag')) {
            $query->whereHas('tags', fn ($q) => $q->whereIn('name', $tags));
        }

        return Search::apply($query, $request->string('q')->toString(), ['name'], ['email', 'gstin'], phone: true);
    }

    public function store(CompanyRequest $request): JsonResponse
    {
        $data = $request->validated();
        $custom = $this->customFields->validate('company', (array) ($data['custom_fields'] ?? []), true);
        $attributes = $this->attributes($data) + ['owner_id' => $this->viewer->id()];
        if (! empty($attributes['gstin']) && Company::query()->where('gstin', $attributes['gstin'])->exists()) {
            throw ValidationException::withMessages(['gstin' => ['A company with this GSTIN is already in your CRM.']]);
        }

        $company = DB::transaction(function () use ($attributes, $data, $custom): Company {
            $company = Company::query()->create($attributes);
            $company->syncTagNames($data['tags'] ?? []);
            $this->customFields->save($company, $custom);
            Timeline::log('system', 'Company created', ['company_id' => $company->id]);

            return $company;
        });

        return new JsonResponse(['data' => $this->detail($company->refresh())], 201);
    }

    public function show(string $company): JsonResponse
    {
        $record = $this->records->find(Company::class, $company);
        $contacts = $this->records->visible(Contact::class)->with(['company', 'tags'])->where('company_id', $record->id)->orderBy('name')->limit(100)->get();
        $deals = $this->records->visible(Deal::class)->with(['stage', 'pipeline', 'contact', 'company'])->where('company_id', $record->id)->latest()->limit(50)->get();
        $activities = Activity::query()->with(['contact', 'lead', 'deal'])->where('company_id', $record->id)->orderByDesc('occurred_at')->orderByDesc('id')->limit(25)->get();
        $documents = Document::query()->with('file')->where('documentable_type', 'company')->where('documentable_id', $record->id)->latest()->get();
        $this->present->prime(array_merge([$record->owner_id], $contacts->pluck('owner_id')->all(), $deals->pluck('owner_id')->all(), $activities->pluck('actor_id')->all(), $documents->pluck('uploaded_by')->all()));

        return new JsonResponse(['data' => $this->detail($record) + [
            'contacts' => $contacts->map(fn (Contact $c) => $this->present->contact($c))->values(),
            'deals' => $deals->map(fn (Deal $d) => $this->present->deal($d))->values(),
            'activities' => $activities->map(fn (Activity $a) => $this->present->activity($a))->values(),
            'documents' => $documents->map(fn (Document $d) => $this->present->document($d))->values(),
            'invoices' => [],
        ]]);
    }

    public function update(CompanyRequest $request, string $company): JsonResponse
    {
        $record = $this->records->find(Company::class, $company);
        $data = $request->validated();
        $custom = $this->customFields->validate('company', (array) ($data['custom_fields'] ?? []), false);
        $attributes = $this->attributes($data);
        if (! empty($attributes['gstin']) && Company::query()->where('gstin', $attributes['gstin'])->whereKeyNot($record->id)->exists()) {
            throw ValidationException::withMessages(['gstin' => ['A company with this GSTIN is already in your CRM.']]);
        }
        DB::transaction(function () use ($record, $data, $attributes, $custom): void {
            $record->updateLocked((int) $data['lock_version'], $attributes);
            if (array_key_exists('tags', $data)) {
                $record->syncTagNames($data['tags']);
            }
            $this->customFields->save($record, $custom);
        });

        return new JsonResponse(['data' => $this->detail($record->refresh())]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:1000'], 'ids.*' => ['string', 'size:26']]);
        $companies = $this->records->visible(Company::class)->whereIn('ulid', $data['ids'])->get();
        DB::transaction(fn () => $companies->each->delete());
        Audit::record('companies.deleted', null, ['count' => $companies->count(), 'ids' => $companies->pluck('ulid')->all()]);

        return new JsonResponse(['data' => ['deleted' => $companies->pluck('ulid')->values()]]);
    }

    public function restore(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:1000'], 'ids.*' => ['string', 'size:26']]);
        $companies = $this->records->visible(Company::class)->onlyTrashed()->whereIn('ulid', $data['ids'])->get();
        DB::transaction(fn () => $companies->each->restore());

        return new JsonResponse(['data' => ['restored' => $companies->pluck('ulid')->values()]]);
    }

    /**
     * Contacts, open deals and open pipeline value per company, in two grouped queries.
     *
     * @param  Collection<int, Company>  $companies
     * @return array<int, array{contacts: int, open_deals: int, pipeline_value: string}>
     */
    private function stats(Collection $companies): array
    {
        $ids = $companies->pluck('id')->all();
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach (Contact::query()->whereIn('company_id', $ids)->groupBy('company_id')->selectRaw('company_id, count(*) as n')->get() as $row) {
            $out[(int) $row->getAttribute('company_id')]['contacts'] = (int) $row->getAttribute('n');
        }
        $open = Deal::query()->whereIn('deals.company_id', $ids)
            ->join('deal_stages', 'deal_stages.id', '=', 'deals.stage_id')->where('deal_stages.kind', 'open')
            ->groupBy('deals.company_id')->selectRaw('deals.company_id, count(*) as n, coalesce(sum(deals.value), 0) as v')->get();
        foreach ($open as $row) {
            $id = (int) $row->getAttribute('company_id');
            $out[$id]['open_deals'] = (int) $row->getAttribute('n');
            $out[$id]['pipeline_value'] = (string) $row->getAttribute('v');
        }

        /** @var array<int, array{contacts: int, open_deals: int, pipeline_value: string}> */
        return $out;
    }

    /** @return array<string, mixed> */
    private function detail(Company $company): array
    {
        $company->loadMissing('tags');

        return $this->present->company($company, $this->stats(new Collection([$company]))[$company->id] ?? []) + ['custom_fields' => $this->customFields->values($company)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $attributes = array_intersect_key($data, array_flip(['name', 'legal_name', 'gstin', 'industry', 'size', 'website', 'email', 'city', 'state', 'billing_address']));
        if (! empty($attributes['gstin'])) {
            $attributes['gstin'] = strtoupper((string) $attributes['gstin']);
            $attributes['state_code'] = substr($attributes['gstin'], 0, 2);
        }
        if (array_key_exists('phone', $data)) {
            $attributes['phone'] = $data['phone'] === null || trim((string) $data['phone']) === '' ? null
                : (Phone::normalise((string) $data['phone']) ?? throw ValidationException::withMessages(['phone' => ['Enter a valid phone number.']]));
        }
        if (array_key_exists('owner_id', $data)) {
            $attributes['owner_id'] = $this->people->idOrFail($data['owner_id'], 'owner_id') ?? $this->viewer->id();
        }

        return $attributes;
    }
}
