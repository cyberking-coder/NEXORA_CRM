<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Http\Presenters\CrmPresenter;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Support\Listing;
use App\Modules\Crm\Support\Notifier;
use App\Modules\Crm\Support\People;
use App\Modules\Crm\Support\Records;
use App\Modules\Crm\Support\Sequences;
use App\Modules\Crm\Support\Timeline;
use App\Modules\Identity\Contracts\Viewer;
use App\Support\Audit\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Support tickets MVP (D-029): TKT-000123, status and priority with due times. */
final class TicketController
{
    private const SORTS = ['created_at' => 'tickets.created_at', 'updated_at' => 'tickets.updated_at', 'due_at' => 'tickets.due_at', 'number' => 'tickets.number', 'priority' => 'tickets.priority'];

    public function __construct(
        private readonly Records $records,
        private readonly CrmPresenter $present,
        private readonly People $people,
        private readonly Viewer $viewer,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = $this->records->visible(Ticket::class)->with(['contact', 'company']);
        if ($statuses = Listing::filterValues($request, 'status')) {
            $query->whereIn('status', $statuses);
        }
        if ($priorities = Listing::filterValues($request, 'priority')) {
            $query->whereIn('priority', $priorities);
        }
        if ($assignees = Listing::filterValues($request, 'assignee')) {
            $query->whereIn('assignee_id', array_map(fn (string $a) => $a === 'me' ? $this->viewer->id() : (int) $this->people->idOrFail($a, 'filter.assignee'), $assignees));
        }
        if ($contacts = Listing::filterValues($request, 'contact')) {
            $query->whereIn('contact_id', array_values($this->records->ids(Contact::class, $contacts)) ?: [0]);
        }
        if ($request->boolean('filter.overdue')) {
            $query->whereIn('status', ['Open', 'Pending'])->where('due_at', '<', now());
        }
        $term = $request->string('q')->toString();
        if ($term !== '') {
            $query->where(fn ($q) => $q->where('number', strtoupper($term))->orWhere('subject', 'like', '%'.addcslashes($term, '%_\\').'%'));
        }
        [$items, $meta] = Listing::paginate($query, $request, self::SORTS);
        $this->present->prime($items->pluck('assignee_id'));

        return new JsonResponse(['data' => $items->map(fn (Ticket $t) => $this->present->ticket($t))->values(), 'meta' => $meta]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:191'],
            'description' => ['nullable', 'string', 'max:20000'],
            'priority' => ['nullable', Rule::in(Ticket::PRIORITIES)],
            'contact_id' => ['required', 'string', 'size:26'],
            'assignee_id' => ['nullable', 'string', 'size:26'],
        ]);
        $contact = $this->records->find(Contact::class, $data['contact_id']);
        $priority = $data['priority'] ?? 'Medium';

        $ticket = DB::transaction(function () use ($data, $contact, $priority): Ticket {
            $ticket = Ticket::query()->create([
                'number' => 'TKT-'.str_pad((string) Sequences::next('ticket'), 6, '0', STR_PAD_LEFT),
                'subject' => $data['subject'],
                'description' => $data['description'] ?? null,
                'status' => 'Open',
                'priority' => $priority,
                'contact_id' => $contact->id,
                'company_id' => $contact->company_id,
                'assignee_id' => $this->people->idOrFail($data['assignee_id'] ?? null, 'assignee_id') ?? $this->viewer->id(),
                'due_at' => now()->addHours(Ticket::DUE_HOURS[$priority]),
            ]);
            Timeline::log('ticket', "Ticket {$ticket->number} opened: {$ticket->subject}", ['ticket_id' => $ticket->id, 'contact_id' => $contact->id, 'company_id' => $contact->company_id]);
            Notifier::notify($ticket->assignee_id, 'ticket', "{$ticket->number} was assigned to you", "/tickets/{$ticket->ulid}");

            return $ticket;
        });

        return new JsonResponse(['data' => $this->present->ticket($ticket->load(['contact', 'company']))], 201);
    }

    public function show(string $ticket): JsonResponse
    {
        $record = $this->records->find(Ticket::class, $ticket)->load(['contact', 'company']);
        $activities = Activity::query()->with(['contact', 'lead', 'deal'])->where('ticket_id', $record->id)->orderByDesc('occurred_at')->orderByDesc('id')->limit(50)->get();
        $this->present->prime(array_merge([$record->assignee_id], $activities->pluck('actor_id')->all()));

        return new JsonResponse(['data' => $this->present->ticket($record) + [
            'activities' => $activities->map(fn (Activity $a) => $this->present->activity($a))->values(),
        ]]);
    }

    public function update(Request $request, string $ticket): JsonResponse
    {
        $record = $this->records->find(Ticket::class, $ticket);
        $data = $request->validate([
            'lock_version' => ['required', 'integer'],
            'subject' => ['sometimes', 'string', 'max:191'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'status' => ['sometimes', Rule::in(Ticket::STATUSES)],
            'priority' => ['sometimes', Rule::in(Ticket::PRIORITIES)],
            'assignee_id' => ['sometimes', 'nullable', 'string', 'size:26'],
        ]);
        $attributes = array_intersect_key($data, array_flip(['subject', 'description', 'status', 'priority']));
        if (array_key_exists('assignee_id', $data)) {
            $attributes['assignee_id'] = $this->people->idOrFail($data['assignee_id'], 'assignee_id');
        }
        if (isset($data['priority']) && $data['priority'] !== $record->priority && in_array($record->status, ['Open', 'Pending'], true)) {
            $attributes['due_at'] = $record->created_at->copy()->addHours(Ticket::DUE_HOURS[$data['priority']]);
        }
        if (isset($data['status']) && $data['status'] !== $record->status) {
            $attributes['resolved_at'] = $data['status'] === 'Resolved' ? now() : ($data['status'] === 'Closed' ? ($record->resolved_at ?? now()) : null);
            $attributes['closed_at'] = $data['status'] === 'Closed' ? now() : null;
        }
        $previousAssignee = $record->assignee_id;
        DB::transaction(function () use ($record, $data, $attributes): void {
            $record->updateLocked((int) $data['lock_version'], $attributes);
            if ($record->wasChanged('status')) {
                Timeline::log('ticket', "{$record->number} is now {$record->status}", ['ticket_id' => $record->id, 'contact_id' => $record->contact_id]);
            }
        });
        if ($record->assignee_id !== $previousAssignee) {
            Notifier::notify($record->assignee_id, 'ticket', "{$record->number} was assigned to you", "/tickets/{$record->ulid}");
        }

        return new JsonResponse(['data' => $this->present->ticket($record->refresh()->load(['contact', 'company']))]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:1000'], 'ids.*' => ['string', 'size:26']]);
        $tickets = $this->records->visible(Ticket::class)->whereIn('ulid', $data['ids'])->get();
        DB::transaction(fn () => $tickets->each->delete());
        Audit::record('tickets.deleted', null, ['ids' => $tickets->pluck('ulid')->all()]);

        return new JsonResponse(['data' => ['deleted' => $tickets->pluck('ulid')->values()]]);
    }
}
