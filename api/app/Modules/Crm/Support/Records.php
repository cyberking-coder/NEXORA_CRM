<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Task;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Identity\Contracts\Viewer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * Finds records by public id inside what the viewer may see. A record in another business,
 * deleted, or outside the viewer's visibility is the same 404 (spec §4: no existence leaks).
 */
final class Records
{
    /** Owner-like columns per record type. */
    public const OWNER_COLUMNS = [
        Lead::class => ['owner_id'],
        Contact::class => ['owner_id'],
        Company::class => ['owner_id'],
        Deal::class => ['owner_id'],
        Ticket::class => ['assignee_id'],
        Task::class => ['assignee_id'],
    ];

    /** Public type names used in URLs and morph columns. */
    public const TYPES = [
        'lead' => Lead::class,
        'contact' => Contact::class,
        'company' => Company::class,
        'deal' => Deal::class,
        'ticket' => Ticket::class,
    ];

    public function __construct(private readonly Viewer $viewer) {}

    /**
     * Timeline entries on a contact, lead or deal the viewer can see (feeds). Someone who sees
     * everything needs no per-record check, which keeps the feed fast at scale.
     *
     * @param  Builder<Activity>  $query
     * @return Builder<Activity>
     */
    public function visibleActivities(Builder $query): Builder
    {
        if ($this->viewer->visibility() === 'all') {
            return $query->where(fn ($q) => $q->whereNotNull('activities.contact_id')->orWhereNotNull('activities.lead_id')->orWhereNotNull('activities.deal_id'));
        }

        return $query->where(fn ($q) => $q->whereIn('activities.contact_id', $this->visible(Contact::class)->select('contacts.id'))
            ->orWhereIn('activities.lead_id', $this->visible(Lead::class)->select('leads.id'))
            ->orWhereIn('activities.deal_id', $this->visible(Deal::class)->select('deals.id')));
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $class
     * @return Builder<T>
     */
    public function visible(string $class): Builder
    {
        return Visibility::apply($class::query(), $this->viewer, self::OWNER_COLUMNS[$class] ?? ['owner_id']);
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $class
     * @return T
     */
    public function find(string $class, string $ulid, bool $withTrashed = false): Model
    {
        $query = $this->visible($class);
        if ($withTrashed && method_exists($class, 'bootSoftDeletes')) {
            $query->withTrashed(); // @phpstan-ignore method.notFound
        }
        $record = strlen($ulid) === 26 ? $query->where('ulid', $ulid)->first() : null;
        if ($record === null) {
            throw (new ModelNotFoundException)->setModel($class);
        }

        return $record;
    }

    /**
     * Internal ids for a list of public ids the viewer may see; unknown ids are dropped.
     *
     * @param  class-string<Model>  $class
     * @param  list<string>  $ulids
     * @return array<string, int> ulid → id
     */
    public function ids(string $class, array $ulids, bool $withTrashed = false): array
    {
        if ($ulids === []) {
            return [];
        }
        $query = $this->visible($class)->whereIn('ulid', array_values(array_unique($ulids)));
        if ($withTrashed) {
            $query->withTrashed(); // @phpstan-ignore method.notFound
        }

        /** @var array<string, int> */
        return $query->pluck('id', 'ulid')->all();
    }

    /**
     * Resolve an optional public id to an internal id, or fail validation on that field.
     *
     * @param  class-string<Model>  $class
     */
    public function idOrFail(string $class, ?string $ulid, string $field): ?int
    {
        if ($ulid === null || $ulid === '') {
            return null;
        }
        $id = $this->ids($class, [$ulid])[$ulid] ?? null;
        if ($id === null) {
            throw ValidationException::withMessages([$field => ['Choose a record that exists.']]);
        }

        return $id;
    }
}
