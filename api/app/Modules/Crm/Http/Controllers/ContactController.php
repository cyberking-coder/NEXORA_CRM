<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Actions\EraseContact;
use App\Modules\Crm\Actions\FindDuplicates;
use App\Modules\Crm\Actions\MergeRecords;
use App\Modules\Crm\Http\Presenters\CrmPresenter;
use App\Modules\Crm\Http\Requests\ContactRequest;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\Document;
use App\Modules\Crm\Models\Tag;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Support\CustomFields;
use App\Modules\Crm\Support\Listing;
use App\Modules\Crm\Support\Notifier;
use App\Modules\Crm\Support\People;
use App\Modules\Crm\Support\Phone;
use App\Modules\Crm\Support\Records;
use App\Modules\Crm\Support\Search;
use App\Modules\Crm\Support\Timeline;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\Viewer;
use App\Modules\Tenancy\Support\PlanLimits;
use App\Modules\Tenancy\Support\Tenancy;
use App\Support\Audit\Audit;
use App\Support\Http\ProblemException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Contacts: the people you sell to, with their timeline, deals, documents and tickets. */
final class ContactController
{
    private const SORTS = [
        'created_at' => 'contacts.created_at',
        'name' => 'contacts.name',
        'status' => 'contacts.status',
        'source' => 'contacts.source',
        'city' => 'contacts.city',
        'last_activity_at' => 'contacts.last_activity_at',
    ];

    public function __construct(
        private readonly Records $records,
        private readonly CrmPresenter $present,
        private readonly People $people,
        private readonly Viewer $viewer,
        private readonly CustomFields $customFields,
        private readonly Members $members,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = $this->filtered($request)->with(['company', 'tags']);
        $sort = (string) $request->query('sort', '-created_at');
        [$items, $meta] = match (ltrim($sort, '-')) {
            'owner' => Listing::paginateByGroups($query, $request, 'owner_id', $this->ownersByName(), $sort),
            'company' => Listing::paginateByGroups($query, $request, 'company_id', array_values(Company::query()->orderBy('name')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all()), $sort),
            default => Listing::paginate($query, $request, self::SORTS),
        };
        $this->present->prime($items->pluck('owner_id'));

        return new JsonResponse(['data' => $items->map(fn (Contact $c) => $this->present->contact($c))->values(), 'meta' => $meta]);
    }

    /**
     * Owner ids in name order for the owner sort. Owners live in Identity, so the order comes
     * from the member list (a handful of people), not a join (D-072, D-104).
     *
     * @return list<int>
     */
    private function ownersByName(): array
    {
        $members = $this->members->active();
        usort($members, fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']));

        return array_map(fn (array $m) => (int) $m['internal_id'], $members);
    }

    /**
     * What the Contacts filters offer and the view tab counts, over the contacts the viewer
     * can see: tags in use, the 200 commonest cities, 200 most recently changed companies.
     */
    public function facets(): JsonResponse
    {
        $visible = fn () => $this->records->visible(Contact::class);
        $since = now()->subDays(7);
        $cities = $visible()->whereNotNull('city')->groupBy('city')->select('city')->selectRaw('count(*) as n')
            ->orderByDesc('n')->limit(200)->pluck('city')->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
        $tags = Tag::query()->whereExists(fn ($q) => $q->selectRaw('1')->from('taggables')->whereColumn('taggables.tag_id', 'tags.id')->where('taggable_type', 'contact'))
            ->orderBy('name')->pluck('name');
        $companies = $this->records->visible(Company::class)->orderByDesc('updated_at')->limit(200)->get(['ulid', 'name'])
            ->map(fn (Company $c) => ['id' => $c->ulid, 'name' => $c->name])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        return new JsonResponse(['data' => [
            'tags' => $tags,
            'cities' => $cities,
            'companies' => $companies,
            'counts' => [
                'all' => $visible()->count(),
                'mine' => $visible()->where('owner_id', $this->viewer->id())->count(),
                'new' => $visible()->where('created_at', '>=', $since)->count(),
                'hot' => $visible()->whereHas('tags', fn ($q) => $q->where('name', 'Hot'))->count(),
            ],
        ]]);
    }

    /** @return Builder<Contact> */
    public function filtered(Request $request): Builder
    {
        $query = $this->records->visible(Contact::class);
        if ($statuses = Listing::filterValues($request, 'status')) {
            $query->whereIn('status', $statuses);
        }
        if ($sources = Listing::filterValues($request, 'source')) {
            $query->whereIn('source', $sources);
        }
        if ($lifecycles = Listing::filterValues($request, 'lifecycle')) {
            $query->whereIn('lifecycle', $lifecycles);
        }
        if ($owners = Listing::filterValues($request, 'owner')) {
            $query->whereIn('owner_id', array_map(fn (string $o) => $o === 'me' ? $this->viewer->id() : (int) $this->people->idOrFail($o, 'filter.owner'), $owners));
        }
        if ($companies = Listing::filterValues($request, 'company')) {
            $query->whereIn('company_id', array_values($this->records->ids(Company::class, $companies)) ?: [0]);
        }
        if ($tags = Listing::filterValues($request, 'tag')) {
            $query->whereHas('tags', fn ($q) => $q->whereIn('name', $tags));
        }
        if ($cities = Listing::filterValues($request, 'city')) {
            $query->whereIn('city', $cities);
        }
        if ($from = $request->date('filter.created_from')) {
            $query->where('created_at', '>=', $from->startOfDay());
        }
        if ($to = $request->date('filter.created_to')) {
            $query->where('created_at', '<=', $to->endOfDay());
        }
        // Last activity buckets (the Contacts screen's filter), any of: today, 7d, 30d, older, none.
        if ($buckets = array_intersect(Listing::filterValues($request, 'activity'), ['today', '7d', '30d', 'older', 'none'])) {
            $query->where(function (Builder $q) use ($buckets): void {
                foreach ($buckets as $bucket) {
                    match ($bucket) {
                        'none' => $q->orWhereNull('last_activity_at'),
                        'older' => $q->orWhere('last_activity_at', '<', now()->subDays(30)),
                        default => $q->orWhere('last_activity_at', '>=', now()->subDays(['today' => 1, '7d' => 7, '30d' => 30][$bucket])),
                    };
                }
            });
        }
        if ($request->filled('filter.inactive_days')) {
            $days = max(1, (int) $request->input('filter.inactive_days'));
            $query->where(fn (Builder $q) => $q->whereNull('last_activity_at')->orWhere('last_activity_at', '<', now()->subDays($days)));
        }

        return Search::apply($query, $request->string('q')->toString(), ['name']);
    }

    public function store(ContactRequest $request, FindDuplicates $duplicates, PlanLimits $limits, Tenancy $tenancy): JsonResponse
    {
        $data = $request->validated();
        $attributes = $this->attributes($data) + ['owner_id' => $this->viewer->id()];
        $custom = $this->customFields->validate('contact', (array) ($data['custom_fields'] ?? []), true);
        $found = $duplicates->find($attributes['email'] ?? null, $attributes['phone'] ?? null);
        $duplicates->refuseExact($found, $request->boolean('allow_duplicate'));
        $limits->assertWithin($tenancy->require(), 'contacts');

        $contact = DB::transaction(function () use ($attributes, $data, $custom): Contact {
            $contact = Contact::query()->create($attributes + ['status' => 'New']);
            $contact->syncTagNames($data['tags'] ?? []);
            $this->customFields->save($contact, $custom);
            Timeline::log('system', 'Contact created', ['contact_id' => $contact->id, 'company_id' => $contact->company_id]);

            return $contact;
        });

        return new JsonResponse(['data' => $this->presentOne($contact->refresh())], 201);
    }

    public function show(string $contact): JsonResponse
    {
        $record = $this->records->find(Contact::class, $contact);
        $record->load(['company', 'tags']);

        $deals = Deal::query()->with(['stage', 'pipeline', 'contact', 'company'])->where('contact_id', $record->id)->latest()->limit(50)->get();
        $activities = Activity::query()->with(['contact', 'lead', 'deal'])->where('contact_id', $record->id)->orderByDesc('occurred_at')->orderByDesc('id')->limit(25)->get();
        $documents = Document::query()->with('file')->where('documentable_type', 'contact')->where('documentable_id', $record->id)->latest()->get();
        $tickets = Ticket::query()->with(['contact', 'company'])->where('contact_id', $record->id)->latest()->limit(50)->get();
        $followers = DB::table('followers')->where('followable_type', 'contact')->where('followable_id', $record->id)->pluck('user_id')->all();

        $this->present->prime(array_merge([$record->owner_id], $followers, $deals->pluck('owner_id')->all(), $activities->pluck('actor_id')->all(), $documents->pluck('uploaded_by')->all(), $tickets->pluck('assignee_id')->all()));

        return new JsonResponse(['data' => $this->presentOne($record) + [
            'deals' => $deals->map(fn (Deal $d) => $this->present->deal($d))->values(),
            'activities' => $activities->map(fn (Activity $a) => $this->present->activity($a))->values(),
            'documents' => $documents->map(fn (Document $d) => $this->present->document($d))->values(),
            'tickets' => $tickets->map(fn (Ticket $t) => $this->present->ticket($t))->values(),
            'followers' => array_values(array_filter(array_map(fn (int $id) => $this->present->person($id), $followers))),
            'following' => in_array($this->viewer->id(), $followers, true),
            // Invoices arrive with Finance (Phase 4).
            'invoices' => [],
        ]]);
    }

    public function update(ContactRequest $request, string $contact, FindDuplicates $duplicates): JsonResponse
    {
        $record = $this->records->find(Contact::class, $contact);
        if ($record->anonymised_at !== null) {
            throw new ProblemException(409, 'contact.anonymised', 'This contact’s personal data was erased and can’t be changed.');
        }
        $data = $request->validated();
        $attributes = $this->attributes($data);
        $custom = $this->customFields->validate('contact', (array) ($data['custom_fields'] ?? []), false);
        if (array_key_exists('email', $attributes) || array_key_exists('phone', $attributes)) {
            $duplicates->refuseExact($duplicates->find(
                array_key_exists('email', $attributes) ? $attributes['email'] : null,
                array_key_exists('phone', $attributes) ? $attributes['phone'] : null,
                except: ['type' => 'contact', 'id' => $record->id],
            ), $request->boolean('allow_duplicate'));
        }

        $previousOwner = $record->owner_id;
        DB::transaction(function () use ($record, $data, $attributes, $custom): void {
            $record->updateLocked((int) $data['lock_version'], $attributes);
            if (array_key_exists('tags', $data)) {
                $record->syncTagNames($data['tags']);
            }
            $this->customFields->save($record, $custom);
            if ($record->wasChanged('status')) {
                Timeline::log('change', "Status changed to {$record->status}", ['contact_id' => $record->id]);
            }
        });
        if ($record->owner_id !== $previousOwner) {
            Notifier::notify($record->owner_id, 'lead', "{$record->name} is now yours", "/contacts/{$record->ulid}");
        }

        return new JsonResponse(['data' => $this->presentOne($record->refresh()->load(['company', 'tags']))]);
    }

    /** Soft-delete several contacts; Undo restores them within 30 days (D-005). */
    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:1000'], 'ids.*' => ['string', 'size:26']]);
        $contacts = $this->records->visible(Contact::class)->whereIn('ulid', $data['ids'])->get();
        DB::transaction(fn () => $contacts->each->delete());
        Audit::record('contacts.deleted', null, ['count' => $contacts->count(), 'ids' => $contacts->pluck('ulid')->all()]);

        return new JsonResponse(['data' => ['deleted' => $contacts->pluck('ulid')->values()]]);
    }

    public function restore(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:1000'], 'ids.*' => ['string', 'size:26']]);
        $contacts = $this->records->visible(Contact::class)->onlyTrashed()->whereIn('ulid', $data['ids'])->get();
        DB::transaction(fn () => $contacts->each->restore());

        return new JsonResponse(['data' => ['restored' => $contacts->pluck('ulid')->values()]]);
    }

    public function merge(Request $request, string $contact, MergeRecords $merge): JsonResponse
    {
        $primary = $this->records->find(Contact::class, $contact);
        $data = $request->validate(['duplicate_id' => ['required', 'string', 'size:26']]);
        $duplicate = $this->records->find(Contact::class, $data['duplicate_id']);

        return new JsonResponse(['data' => $this->presentOne($merge->contacts($primary, $duplicate)->load(['company', 'tags']))]);
    }

    public function follow(string $contact): JsonResponse
    {
        $record = $this->records->find(Contact::class, $contact);
        DB::table('followers')->insertOrIgnore(['tenant_id' => $record->tenant_id, 'user_id' => $this->viewer->id(), 'followable_type' => 'contact', 'followable_id' => $record->id, 'created_at' => now()]);

        return new JsonResponse(['data' => ['following' => true]]);
    }

    public function unfollow(string $contact): JsonResponse
    {
        $record = $this->records->find(Contact::class, $contact);
        DB::table('followers')->where(['user_id' => $this->viewer->id(), 'followable_type' => 'contact', 'followable_id' => $record->id])->delete();

        return new JsonResponse(['data' => ['following' => false]]);
    }

    /** DPDP Act: everything held about a person, as JSON (spec §15). */
    public function personalData(string $contact, EraseContact $erase): JsonResponse
    {
        $record = $this->records->find(Contact::class, $contact);
        Audit::record('contacts.data_exported', $record);

        return new JsonResponse(['data' => $erase->export($record)]);
    }

    /** DPDP Act erasure: personal fields are anonymised, business records stay (D-017). */
    public function erase(Request $request, string $contact, EraseContact $erase): JsonResponse
    {
        $record = $this->records->find(Contact::class, $contact);
        $request->validate(['confirm' => ['required', 'accepted']]);
        $erase->erase($record);

        return new JsonResponse(['data' => $this->presentOne($record->refresh()->load(['company', 'tags']))]);
    }

    /** @return array<string, mixed> */
    private function presentOne(Contact $contact): array
    {
        $contact->loadMissing(['company', 'tags']);

        return $this->present->contact($contact) + ['custom_fields' => $this->customFields->values($contact)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $attributes = array_intersect_key($data, array_flip(['first_name', 'last_name', 'email', 'job_title', 'city', 'state', 'source', 'status', 'lifecycle']));
        if (($attributes['email'] ?? null) !== null) {
            $attributes['email'] = mb_strtolower(trim((string) $attributes['email']));
        }
        if (array_key_exists('phone', $data)) {
            $attributes['phone'] = $data['phone'] === null || trim((string) $data['phone']) === '' ? null
                : (Phone::normalise((string) $data['phone']) ?? throw ValidationException::withMessages(['phone' => ['Enter a valid phone number, for example +91 98765 43210.']]));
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
