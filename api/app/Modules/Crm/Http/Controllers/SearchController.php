<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Http\Presenters\CrmPresenter;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Support\Records;
use App\Modules\Crm\Support\Search;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\Viewer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Global search (⌘K) and the record pickers in forms (D-024). */
final class SearchController
{
    public const LOOKUP_TYPES = ['contact', 'company', 'lead', 'deal', 'member'];

    private const PERMISSIONS = ['lead' => 'leads.view', 'contact' => 'contacts.view', 'company' => 'companies.view', 'deal' => 'deals.view'];

    public function __construct(
        private readonly Records $records,
        private readonly Viewer $viewer,
        private readonly Members $members,
    ) {}

    /** Top 5 matches per type the viewer may see, for the command palette. */
    public function search(Request $request): JsonResponse
    {
        $term = trim((string) $request->validate(['q' => ['required', 'string', 'max:100']])['q']);

        return new JsonResponse(['data' => [
            'leads' => $this->matches('lead', $term, 5),
            'contacts' => $this->matches('contact', $term, 5),
            'companies' => $this->matches('company', $term, 5),
            'deals' => $this->matches('deal', $term, 5),
            'tickets' => $this->tickets($term),
            // Invoices arrive with Finance (Phase 4).
            'invoices' => [],
        ]]);
    }

    /**
     * RecordPicker options (D-024): without q, the 5 most recently changed; with q (2+
     * characters), up to 20 matches.
     */
    public function lookup(Request $request, string $type): JsonResponse
    {
        $request->merge(['type' => $type]);
        $data = $request->validate(['type' => [Rule::in(self::LOOKUP_TYPES)], 'q' => ['nullable', 'string', 'max:100'], 'id' => ['nullable', 'string', 'max:26']]);
        $term = trim((string) ($data['q'] ?? ''));
        $limit = $term === '' ? 5 : 20;
        // `id` names one record, so a form can show the one it was opened with.
        $id = isset($data['id']) ? (string) $data['id'] : null;

        if ($type === 'member') {
            $all = collect($this->members->active());
            if ($term !== '') {
                $all = $all->filter(fn (array $m) => stripos($m['name'], $term) !== false || stripos($m['email'], $term) !== false);
            }
            if ($id !== null) {
                $all = $all->filter(fn (array $m) => (string) $m['id'] === $id);
            }

            return new JsonResponse(['data' => $all->take($limit)->map(fn (array $m) => ['id' => $m['id'], 'name' => $m['name'], 'detail' => $m['role']])->values()]);
        }

        return new JsonResponse(['data' => $this->matches($type, $term, $limit, $id)]);
    }

    /** @return list<array{id: string, name: string, detail: string|null, status: string|null, value?: string}> */
    private function matches(string $type, string $term, int $limit, ?string $id = null): array
    {
        if (! $this->viewer->can(self::PERMISSIONS[$type])) {
            return [];
        }

        switch ($type) {
            case 'lead':
                $query = $this->records->visible(Lead::class)->where('status', '!=', 'Converted')->whereNull('merged_into_id');
                $rows = $this->filter($query, $term, ['name', 'company_name'], ['email'], true)->when($id !== null, fn (Builder $q) => $q->where('leads.ulid', $id))->orderByDesc('updated_at')->limit($limit)->get();

                return array_values($rows->map(fn (Lead $l) => ['id' => $l->ulid, 'name' => $l->name, 'detail' => $l->company_name ?? $l->email ?? $l->phone, 'status' => $l->status])->all());
            case 'contact':
                $query = $this->records->visible(Contact::class)->with('company');
                $rows = $this->filter($query, $term, ['name'], ['email'], true)->when($id !== null, fn (Builder $q) => $q->where('contacts.ulid', $id))->orderByDesc('updated_at')->limit($limit)->get();

                return array_values($rows->map(fn (Contact $c) => ['id' => $c->ulid, 'name' => $c->name, 'detail' => $c->company->name ?? $c->email ?? $c->phone, 'status' => $c->status])->all());
            case 'company':
                $rows = $this->filter($this->records->visible(Company::class), $term, ['name'], ['email', 'gstin'], true)->when($id !== null, fn (Builder $q) => $q->where('companies.ulid', $id))->orderByDesc('updated_at')->limit($limit)->get();

                return array_values($rows->map(fn (Company $c) => ['id' => $c->ulid, 'name' => $c->name, 'detail' => $c->city, 'status' => null])->all());
            default:
                $query = $this->records->visible(Deal::class)->with(['company', 'contact', 'stage']);
                $rows = $this->filter($query, $term, ['name'], [], false)->orderByDesc('updated_at')->limit($limit)->get();

                return array_values($rows->map(fn (Deal $d) => ['id' => $d->ulid, 'name' => $d->name, 'detail' => $d->company->name ?? $d->contact->name ?? null, 'status' => $d->stage->name, 'value' => CrmPresenter::money($d->value)])->all());
        }
    }

    /**
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @param  list<string>  $fulltext
     * @param  list<string>  $prefix
     * @return Builder<T>
     */
    private function filter(Builder $query, string $term, array $fulltext, array $prefix, bool $phone): Builder
    {
        return $term === '' ? $query : Search::apply($query, $term, $fulltext, $prefix, $phone);
    }

    /** @return list<array{id: string, name: string, detail: null, status: string}> */
    private function tickets(string $term): array
    {
        if (! $this->viewer->can('tickets.view')) {
            return [];
        }

        return array_values($this->records->visible(Ticket::class)
            ->where(fn ($q) => $q->where('number', strtoupper($term))->orWhere('subject', 'like', addcslashes($term, '%_\\').'%'))
            ->limit(5)->get()
            ->map(fn (Ticket $t) => ['id' => $t->ulid, 'name' => "{$t->number} · {$t->subject}", 'detail' => null, 'status' => $t->status])->all());
    }
}
