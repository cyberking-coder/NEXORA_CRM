<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Http\Presenters\CrmPresenter;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Task;
use App\Modules\Crm\Support\Listing;
use App\Modules\Crm\Support\Notifier;
use App\Modules\Crm\Support\People;
use App\Modules\Crm\Support\Records;
use App\Modules\Crm\Support\Timeline;
use App\Modules\Identity\Contracts\Viewer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Tasks: follow-ups with a due time, for yourself or a teammate. */
final class TaskController
{
    private const SORTS = ['due_at' => 'tasks.due_at', 'created_at' => 'tasks.created_at', 'priority' => 'tasks.priority'];

    public function __construct(
        private readonly Records $records,
        private readonly CrmPresenter $present,
        private readonly People $people,
        private readonly Viewer $viewer,
    ) {}

    /** ?filter[when]=overdue|today|upcoming|done&filter[assignee]=me */
    public function index(Request $request): JsonResponse
    {
        $query = $this->records->visible(Task::class)->with(['contact', 'lead', 'deal']);
        $when = $request->input('filter.when');
        $today = now('Asia/Kolkata');
        match ($when) {
            'overdue' => $query->whereNull('done_at')->where('due_at', '<', now()),
            'today' => $query->whereNull('done_at')->whereBetween('due_at', [$today->copy()->startOfDay()->utc(), $today->copy()->endOfDay()->utc()]),
            'upcoming' => $query->whereNull('done_at')->where('due_at', '>=', now()),
            'done' => $query->whereNotNull('done_at'),
            'open' => $query->whereNull('done_at'),
            default => null,
        };
        if ($assignees = Listing::filterValues($request, 'assignee')) {
            $query->whereIn('assignee_id', array_map(fn (string $a) => $a === 'me' ? $this->viewer->id() : (int) $this->people->idOrFail($a, 'filter.assignee'), $assignees));
        }
        if ($contacts = Listing::filterValues($request, 'contact')) {
            $query->whereIn('contact_id', array_values($this->records->ids(Contact::class, $contacts)) ?: [0]);
        }
        if ($leads = Listing::filterValues($request, 'lead')) {
            $query->whereIn('lead_id', array_values($this->records->ids(Lead::class, $leads)) ?: [0]);
        }
        [$items, $meta] = Listing::paginate($query, $request, self::SORTS, 'due_at');
        $this->present->prime($items->pluck('assignee_id'));

        return new JsonResponse(['data' => $items->map(fn (Task $t) => $this->present->task($t))->values(), 'meta' => $meta]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:191'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'priority' => ['nullable', Rule::in(['High', 'Medium', 'Low'])],
            'due_at' => ['required', 'date'],
            'assignee_id' => ['nullable', 'string', 'size:26'],
            'contact_id' => ['nullable', 'string', 'size:26'],
            'lead_id' => ['nullable', 'string', 'size:26'],
            'deal_id' => ['nullable', 'string', 'size:26'],
        ]);
        $contactId = $this->records->idOrFail(Contact::class, $data['contact_id'] ?? null, 'contact_id');
        $task = DB::transaction(function () use ($data, $contactId): Task {
            $task = Task::query()->create([
                'title' => $data['title'],
                'notes' => $data['notes'] ?? null,
                'priority' => $data['priority'] ?? 'Medium',
                'due_at' => Carbon::parse($data['due_at']),
                'assignee_id' => $this->people->idOrFail($data['assignee_id'] ?? null, 'assignee_id') ?? $this->viewer->id(),
                'contact_id' => $contactId,
                'lead_id' => $this->records->idOrFail(Lead::class, $data['lead_id'] ?? null, 'lead_id'),
                'deal_id' => $this->records->idOrFail(Deal::class, $data['deal_id'] ?? null, 'deal_id'),
                'company_id' => $contactId === null ? null : Contact::query()->whereKey($contactId)->value('company_id'),
            ]);
            if ($task->contact_id !== null || $task->lead_id !== null || $task->deal_id !== null) {
                Timeline::log('task', "Task created: {$task->title}", ['contact_id' => $task->contact_id, 'lead_id' => $task->lead_id, 'deal_id' => $task->deal_id]);
            }
            Notifier::notify($task->assignee_id, 'task', "{$this->viewer->name()} gave you a task: {$task->title}", '/tasks');

            return $task;
        });

        return new JsonResponse(['data' => $this->present->task($task->load(['contact', 'lead', 'deal']))], 201);
    }

    public function update(Request $request, string $task): JsonResponse
    {
        $record = $this->records->find(Task::class, $task);
        $data = $request->validate([
            'lock_version' => ['nullable', 'integer'],
            'title' => ['sometimes', 'string', 'max:191'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'priority' => ['sometimes', Rule::in(['High', 'Medium', 'Low'])],
            'due_at' => ['sometimes', 'date'],
            'done' => ['sometimes', 'boolean'],
            'assignee_id' => ['sometimes', 'string', 'size:26'],
        ]);
        $attributes = array_intersect_key($data, array_flip(['title', 'notes', 'priority']));
        if (isset($data['due_at'])) {
            $attributes['due_at'] = Carbon::parse($data['due_at']);
        }
        if (array_key_exists('done', $data)) {
            $attributes['done_at'] = $data['done'] ? ($record->done_at ?? now()) : null;
        }
        if (isset($data['assignee_id'])) {
            $attributes['assignee_id'] = $this->people->idOrFail($data['assignee_id'], 'assignee_id');
        }
        $previous = $record->assignee_id;
        // Ticking a task off needs no version check; editing it does.
        $onlyDone = array_keys($attributes) === ['done_at'];
        if ($onlyDone || ! isset($data['lock_version'])) {
            if (! $onlyDone) {
                throw ValidationException::withMessages(['lock_version' => ['The lock version field is required.']]);
            }
            $record->forceFill($attributes)->save();
        } else {
            $record->updateLocked((int) $data['lock_version'], $attributes);
        }
        if ($record->wasChanged('done_at') && $record->done_at !== null && ($record->contact_id || $record->lead_id || $record->deal_id)) {
            Timeline::log('task', "Task done: {$record->title}", ['contact_id' => $record->contact_id, 'lead_id' => $record->lead_id, 'deal_id' => $record->deal_id]);
        }
        if ($record->assignee_id !== $previous) {
            Notifier::notify($record->assignee_id, 'task', "{$this->viewer->name()} gave you a task: {$record->title}", '/tasks');
        }

        return new JsonResponse(['data' => $this->present->task($record->refresh()->load(['contact', 'lead', 'deal']))]);
    }

    public function destroy(string $task): Response
    {
        $this->records->find(Task::class, $task)->delete();

        return response()->noContent();
    }
}
