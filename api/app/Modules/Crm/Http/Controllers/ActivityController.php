<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Http\Presenters\CrmPresenter;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Support\Notifier;
use App\Modules\Crm\Support\People;
use App\Modules\Crm\Support\Records;
use App\Modules\Crm\Support\Timeline;
use App\Modules\Identity\Contracts\Viewer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The timeline: everything that happened with a record, newest first, and logging to it. */
final class ActivityController
{
    private const PAGE = 25;

    public function __construct(
        private readonly Records $records,
        private readonly CrmPresenter $present,
        private readonly People $people,
        private readonly Viewer $viewer,
    ) {}

    /** Cursor-paged (D-023): ?subject=contact&id=…&cursor=… */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', Rule::in(array_keys(Records::TYPES))],
            'id' => ['required', 'string', 'size:26'],
            'cursor' => ['nullable', 'string', 'max:100'],
            'types' => ['nullable', 'string', 'max:200'],
        ]);
        $subject = $this->subject($data['subject'], $data['id']);
        $query = Activity::query()->with(['contact', 'lead', 'deal'])->where($data['subject'].'_id', $subject->getKey());
        if (! empty($data['types'])) {
            $query->whereIn('type', explode(',', $data['types']));
        }
        if (! empty($data['cursor'])) {
            [$at, $id] = $this->decodeCursor($data['cursor']);
            $query->where(fn ($q) => $q->where('occurred_at', '<', $at)->orWhere(fn ($q) => $q->where('occurred_at', $at)->where('id', '<', $id)));
        }
        $items = $query->orderByDesc('occurred_at')->orderByDesc('id')->limit(self::PAGE + 1)->get();
        $more = $items->count() > self::PAGE;
        $items = $items->take(self::PAGE);
        $this->present->prime($items->pluck('actor_id'));
        $last = $items->last();

        return new JsonResponse([
            'data' => $items->map(fn (Activity $a) => $this->present->activity($a))->values(),
            'meta' => ['next_cursor' => $more && $last !== null ? $this->encodeCursor($last) : null],
        ]);
    }

    /** Log a call, email, WhatsApp, SMS, note or meeting; @mention members to notify them. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', Rule::in(['lead', 'contact', 'company', 'deal', 'ticket'])],
            'id' => ['required', 'string', 'size:26'],
            'type' => ['required', Rule::in(Activity::LOGGABLE)],
            'title' => ['nullable', 'string', 'max:191'],
            'body' => ['required_if:type,note', 'nullable', 'string', 'max:10000'],
            'outcome' => ['nullable', 'string', 'max:40'],
            'duration_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'occurred_at' => ['nullable', 'date', 'before_or_equal:now'],
            'mentions' => ['nullable', 'array', 'max:20'],
            'mentions.*' => ['string', 'size:26'],
        ]);
        $subject = $this->subject($data['subject'], $data['id']);
        $links = $this->links($subject);
        $mentioned = array_values(array_filter(array_map(fn (string $u) => $this->people->idOrFail($u, 'mentions'), $data['mentions'] ?? [])));
        $title = $data['title'] ?? match ($data['type']) {
            'call' => 'Call logged',
            'email' => 'Email logged',
            'whatsapp' => 'WhatsApp message logged',
            'sms' => 'SMS logged',
            'meeting' => 'Meeting logged',
            default => 'Note added',
        };

        $activity = DB::transaction(function () use ($data, $links, $title, $mentioned, $subject): Activity {
            $activity = Timeline::log(
                $data['type'],
                $title,
                $links,
                $data['body'] ?? null,
                array_filter(['outcome' => $data['outcome'] ?? null, 'duration_minutes' => $data['duration_minutes'] ?? null, 'mentions' => $mentioned ?: null], static fn ($v) => $v !== null),
                $this->viewer->id(),
                isset($data['occurred_at']) ? Carbon::parse($data['occurred_at']) : null,
            );
            $name = (string) ($subject->getAttribute('name') ?? $subject->getAttribute('subject') ?? 'a record');
            foreach (array_unique($mentioned) as $userId) {
                Notifier::notify($userId, 'mention', "{$this->viewer->name()} mentioned you on {$name}", $this->href($subject));
            }

            return $activity;
        });

        return new JsonResponse(['data' => $this->present->activity($activity->load(['contact', 'lead', 'deal']))], 201);
    }

    /**
     * Recent activity across the business for the dashboard feed, cursor-paged.
     */
    public function feed(Request $request): JsonResponse
    {
        // Only activity on records the viewer can see.
        $query = $this->records->visibleActivities(Activity::query()->with(['contact', 'lead', 'deal']));
        if ($request->filled('cursor')) {
            [$at, $id] = $this->decodeCursor((string) $request->input('cursor'));
            $query->where(fn ($q) => $q->where('occurred_at', '<', $at)->orWhere(fn ($q) => $q->where('occurred_at', $at)->where('id', '<', $id)));
        }
        $items = $query->orderByDesc('occurred_at')->orderByDesc('id')->limit(self::PAGE + 1)->get();
        $more = $items->count() > self::PAGE;
        $items = $items->take(self::PAGE);
        $this->present->prime($items->pluck('actor_id'));
        $last = $items->last();

        return new JsonResponse([
            'data' => $items->map(fn (Activity $a) => $this->present->activity($a))->values(),
            'meta' => ['next_cursor' => $more && $last !== null ? $this->encodeCursor($last) : null],
        ]);
    }

    private function subject(string $type, string $ulid): Model
    {
        return $this->records->find(Records::TYPES[$type], $ulid);
    }

    /** @return array{lead_id?: int|null, contact_id?: int|null, company_id?: int|null, deal_id?: int|null, ticket_id?: int|null} */
    private function links(Model $subject): array
    {
        return match (true) {
            $subject instanceof Lead => ['lead_id' => $subject->id, 'contact_id' => $subject->converted_contact_id],
            $subject instanceof Contact => ['contact_id' => $subject->id, 'company_id' => $subject->company_id],
            $subject instanceof Company => ['company_id' => $subject->id],
            $subject instanceof Deal => ['deal_id' => $subject->id, 'contact_id' => $subject->contact_id, 'company_id' => $subject->company_id],
            $subject instanceof Ticket => ['ticket_id' => $subject->id, 'contact_id' => $subject->contact_id, 'company_id' => $subject->company_id],
            default => [],
        };
    }

    private function href(Model $subject): string
    {
        $id = (string) $subject->getAttribute('ulid');

        return match (true) {
            $subject instanceof Lead => "/leads/{$id}",
            $subject instanceof Contact => "/contacts/{$id}",
            $subject instanceof Company => "/companies/{$id}",
            $subject instanceof Deal => "/pipeline?deal={$id}",
            $subject instanceof Ticket => "/tickets/{$id}",
            default => '/',
        };
    }

    private function encodeCursor(Activity $a): string
    {
        return rtrim(strtr(base64_encode($a->occurred_at->format('Y-m-d H:i:s.u').'|'.$a->id), '+/', '-_'), '=');
    }

    /** @return array{0: string, 1: int} */
    private function decodeCursor(string $cursor): array
    {
        $raw = base64_decode(strtr($cursor, '-_', '+/'), true);
        $parts = $raw === false ? [] : explode('|', $raw);
        if (count($parts) !== 2 || ! ctype_digit($parts[1]) || strtotime($parts[0]) === false) {
            throw ValidationException::withMessages(['cursor' => ['This page link is no longer valid. Reload the list.']]);
        }

        return [$parts[0], (int) $parts[1]];
    }
}
