<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Presenters;

use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\DealStage;
use App\Modules\Crm\Models\Document;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Pipeline;
use App\Modules\Crm\Models\Task;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\UserNotification;
use App\Modules\Identity\Contracts\Members;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * JSON shapes of CRM records (snake_case, public ids only, ISO-8601 times). People are named
 * through the Identity Members contract, looked up once per request for the whole page.
 */
final class CrmPresenter
{
    /** @var array<int, array{id: string, name: string, email: string}> */
    private array $people = [];

    public function __construct(private readonly Members $members) {}

    /** @param iterable<int|null> $ids */
    public function prime(iterable $ids): self
    {
        $missing = [];
        foreach ($ids as $id) {
            if ($id !== null && ! isset($this->people[$id])) {
                $missing[] = $id;
            }
        }
        if ($missing !== []) {
            $this->people += $this->members->describe($missing);
        }

        return $this;
    }

    /** @return array{id: string, name: string}|null */
    public function person(?int $id): ?array
    {
        if ($id === null) {
            return null;
        }
        $this->prime([$id]);
        $p = $this->people[$id] ?? null;

        return $p === null ? ['id' => '', 'name' => 'Former member'] : ['id' => $p['id'], 'name' => $p['name']];
    }

    /** @return array<string, mixed> */
    public function lead(Lead $l): array
    {
        return [
            'id' => $l->ulid,
            'first_name' => $l->first_name,
            'last_name' => $l->last_name,
            'name' => $l->name,
            'email' => $l->email,
            'phone' => $l->phone,
            'company_name' => $l->company_name,
            'job_title' => $l->job_title,
            'city' => $l->city,
            'state' => $l->state,
            'source' => $l->source,
            'campaign' => $l->campaign,
            'utm' => array_filter(['source' => $l->utm_source, 'medium' => $l->utm_medium, 'campaign' => $l->utm_campaign, 'term' => $l->utm_term, 'content' => $l->utm_content]),
            'status' => $l->status,
            'unqualified_reason' => $l->unqualified_reason,
            'lifecycle' => $l->lifecycle,
            'score' => $l->score,
            'score_band' => $l->score_band,
            'owner' => $this->person($l->owner_id),
            'tags' => $this->tagNames($l),
            'assigned_at' => self::time($l->assigned_at),
            'first_contacted_at' => self::time($l->first_contacted_at),
            'last_activity_at' => self::time($l->last_activity_at),
            'converted_at' => self::time($l->converted_at),
            'converted' => $l->converted_at === null ? null : [
                'contact_id' => $l->convertedContact?->ulid,
                'deal_id' => $l->convertedDeal?->ulid,
            ],
            'created_at' => self::time($l->created_at),
            'updated_at' => self::time($l->updated_at),
            'lock_version' => $l->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    public function contact(Contact $c): array
    {
        return [
            'id' => $c->ulid,
            'first_name' => $c->first_name,
            'last_name' => $c->last_name,
            'name' => $c->name,
            'email' => $c->email,
            'phone' => $c->phone,
            'company' => $c->company === null ? null : ['id' => $c->company->ulid, 'name' => $c->company->name],
            'job_title' => $c->job_title,
            'city' => $c->city,
            'state' => $c->state,
            'source' => $c->source,
            'status' => $c->status,
            'lifecycle' => $c->lifecycle,
            'owner' => $this->person($c->owner_id),
            'tags' => $this->tagNames($c),
            'last_activity_at' => self::time($c->last_activity_at),
            'ai_summary' => $c->ai_summary,
            'anonymised' => $c->anonymised_at !== null,
            'created_at' => self::time($c->created_at),
            'updated_at' => self::time($c->updated_at),
            'lock_version' => $c->lock_version,
        ];
    }

    /**
     * @param  array{contacts?: int, open_deals?: int, pipeline_value?: string|float|int}  $stats
     * @return array<string, mixed>
     */
    public function company(Company $c, array $stats = []): array
    {
        return [
            'id' => $c->ulid,
            'name' => $c->name,
            'legal_name' => $c->legal_name,
            'gstin' => $c->gstin,
            'industry' => $c->industry,
            'size' => $c->size,
            'website' => $c->website,
            'email' => $c->email,
            'phone' => $c->phone,
            'city' => $c->city,
            'state' => $c->state,
            'state_code' => $c->state_code,
            'billing_address' => $c->billing_address,
            'owner' => $this->person($c->owner_id),
            'tags' => $this->tagNames($c),
            'stats' => [
                'contacts' => (int) ($stats['contacts'] ?? 0),
                'open_deals' => (int) ($stats['open_deals'] ?? 0),
                'pipeline_value' => self::money($stats['pipeline_value'] ?? 0),
                // Invoices arrive with Finance (Phase 4).
                'outstanding' => '0.00',
            ],
            'created_at' => self::time($c->created_at),
            'updated_at' => self::time($c->updated_at),
            'lock_version' => $c->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    public function pipeline(Pipeline $p): array
    {
        return [
            'id' => $p->ulid,
            'name' => $p->name,
            'is_default' => $p->is_default,
            'stages' => $p->stages->sortBy('position')->values()->map(fn (DealStage $s) => $this->stage($s))->all(),
            'lock_version' => $p->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    public function stage(DealStage $s): array
    {
        return [
            'id' => $s->ulid,
            'key' => $s->key,
            'name' => $s->name,
            'kind' => $s->kind,
            'probability' => $s->probability,
            'rotting_days' => $s->rotting_days,
            'required_fields' => $s->required_fields ?? [],
            'colour' => $s->colour,
            'position' => $s->position,
        ];
    }

    /** @return array<string, mixed> */
    public function deal(Deal $d): array
    {
        $rotting = $d->stage->rotting_days !== null && $d->stage->kind === 'open' && $d->stage_entered_at !== null
            && $d->stage_entered_at->lt(now()->subDays($d->stage->rotting_days));

        return [
            'id' => $d->ulid,
            'name' => $d->name,
            'value' => self::money($d->value),
            'currency' => $d->currency,
            'pipeline' => ['id' => $d->pipeline->ulid, 'name' => $d->pipeline->name],
            'stage' => ['id' => $d->stage->ulid, 'key' => $d->stage->key, 'name' => $d->stage->name, 'kind' => $d->stage->kind, 'probability' => $d->stage->probability],
            'contact' => $d->contact === null ? null : ['id' => $d->contact->ulid, 'name' => $d->contact->name],
            'company' => $d->company === null ? null : ['id' => $d->company->ulid, 'name' => $d->company->name],
            'owner' => $this->person($d->owner_id),
            'priority' => $d->priority,
            'close_date' => $d->close_date?->toDateString(),
            'position' => (string) $d->position,
            'forecast_category' => $d->forecast_category,
            'stage_entered_at' => self::time($d->stage_entered_at),
            'rotting' => $rotting,
            'won_at' => self::time($d->won_at),
            'lost_at' => self::time($d->lost_at),
            'lost_reason' => $d->lost_reason,
            'lost_note' => $d->lost_note,
            'created_at' => self::time($d->created_at),
            'updated_at' => self::time($d->updated_at),
            'lock_version' => $d->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    public function activity(Activity $a): array
    {
        return [
            'id' => $a->ulid,
            'type' => $a->type,
            'title' => $a->title,
            'body' => $a->body,
            'meta' => $a->meta,
            'actor' => $this->person($a->actor_id),
            'lead' => $a->lead === null ? null : ['id' => $a->lead->ulid, 'name' => $a->lead->name],
            'contact' => $a->contact === null ? null : ['id' => $a->contact->ulid, 'name' => $a->contact->name],
            'deal' => $a->deal === null ? null : ['id' => $a->deal->ulid, 'name' => $a->deal->name],
            'occurred_at' => self::time($a->occurred_at),
        ];
    }

    /** @return array<string, mixed> */
    public function task(Task $t): array
    {
        return [
            'id' => $t->ulid,
            'title' => $t->title,
            'notes' => $t->notes,
            'priority' => $t->priority,
            'due_at' => self::time($t->due_at),
            'done' => $t->done_at !== null,
            'done_at' => self::time($t->done_at),
            'assignee' => $this->person($t->assignee_id),
            'contact' => $t->contact === null ? null : ['id' => $t->contact->ulid, 'name' => $t->contact->name],
            'lead' => $t->lead === null ? null : ['id' => $t->lead->ulid, 'name' => $t->lead->name],
            'deal' => $t->deal === null ? null : ['id' => $t->deal->ulid, 'name' => $t->deal->name],
            'created_at' => self::time($t->created_at),
            'lock_version' => $t->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    public function ticket(Ticket $t): array
    {
        return [
            'id' => $t->ulid,
            'number' => $t->number,
            'subject' => $t->subject,
            'description' => $t->description,
            'status' => $t->status,
            'priority' => $t->priority,
            'contact' => $t->contact === null ? null : ['id' => $t->contact->ulid, 'name' => $t->contact->name],
            'company' => $t->company === null ? null : ['id' => $t->company->ulid, 'name' => $t->company->name],
            'assignee' => $this->person($t->assignee_id),
            'due_at' => self::time($t->due_at),
            'overdue' => $t->due_at !== null && in_array($t->status, ['Open', 'Pending'], true) && $t->due_at->isPast(),
            'resolved_at' => self::time($t->resolved_at),
            'closed_at' => self::time($t->closed_at),
            'created_at' => self::time($t->created_at),
            'updated_at' => self::time($t->updated_at),
            'lock_version' => $t->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    public function document(Document $d): array
    {
        return [
            'id' => $d->ulid,
            'file_id' => $d->file->ulid,
            'name' => $d->file->name,
            'size' => $d->file->size,
            'mime' => $d->file->detected_mime ?? $d->file->declared_mime,
            'status' => $d->file->status,
            'scan_status' => $d->file->scan_status,
            'uploaded_by' => $this->person($d->uploaded_by),
            'created_at' => self::time($d->created_at),
        ];
    }

    /** @return array<string, mixed> */
    public function notification(UserNotification $n): array
    {
        return [
            'id' => $n->ulid,
            'kind' => $n->kind,
            'text' => $n->text,
            'href' => $n->href,
            'read' => $n->read_at !== null,
            'created_at' => self::time($n->created_at),
        ];
    }

    /** @return list<string> */
    private function tagNames(Lead|Contact|Company $record): array
    {
        if ($record->relationLoaded('tags')) {
            return array_values($record->tags->pluck('name')->map(strval(...))->sort()->all());
        }

        return array_values(DB::table('taggables')->join('tags', 'tags.id', '=', 'taggables.tag_id')
            ->where('taggable_type', $record->getMorphClass())->where('taggable_id', $record->getKey())
            ->orderBy('tags.name')->pluck('tags.name')->map(strval(...))->all());
    }

    public static function time(?CarbonInterface $at): ?string
    {
        return $at?->toIso8601String();
    }

    public static function money(string|float|int|null $value): string
    {
        return number_format((float) ($value ?? 0), 2, '.', '');
    }
}
