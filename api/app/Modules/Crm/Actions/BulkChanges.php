<?php

declare(strict_types=1);

namespace App\Modules\Crm\Actions;

use App\Modules\Crm\Models\BulkOperation;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Tag;
use App\Modules\Crm\Support\Notifier;
use App\Support\Audit\Audit;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;

/**
 * Bulk changes to selected rows or to "all N matching" (D-023): change owner / status, add or
 * remove a tag, delete. Previous values are kept so the whole change can be undone.
 */
final class BulkChanges
{
    /** Up to this many rows run in the request; more run in the queue with progress. */
    public const INLINE_LIMIT = 500;

    public const MAX_ROWS = 50_000;

    public const UNDO_HOURS = 24;

    /** Fields each entity allows in a bulk "update". */
    public const UPDATABLE = [
        'lead' => ['owner_id', 'status', 'source'],
        'contact' => ['owner_id', 'status', 'source', 'lifecycle'],
        'company' => ['owner_id'],
        'deal' => ['owner_id', 'priority', 'forecast_category'],
    ];

    public function run(BulkOperation $op): void
    {
        $op->forceFill(['status' => 'running'])->save();
        $class = self::modelClass($op->entity);
        $ids = (array) ($op->query['ids'] ?? []);
        $snapshot = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            DB::transaction(function () use ($op, $class, $chunk, &$snapshot): void {
                $records = $class::query()->whereIn('id', $chunk)->get();
                foreach ($records as $record) {
                    $snapshot[$record->getKey()] = $this->apply($op, $record);
                }
                $op->processed += count($chunk);
                $op->save();
            });
        }
        $op->forceFill(['status' => 'completed', 'finished_at' => now(), 'snapshot' => json_encode($snapshot)])->save();
        Audit::record("{$op->entity}s.bulk_{$op->action}", null, ['operation' => $op->ulid, 'count' => count($snapshot), 'payload' => $op->payload]);
        $newOwner = $op->action === 'update' ? ($op->payload['changes']['owner_id'] ?? null) : null;
        if ($newOwner !== null && $snapshot !== []) {
            Notifier::notify((int) $newOwner, $op->entity === 'deal' ? 'deal' : 'lead', number_format(count($snapshot))." {$op->entity}s were assigned to you", '/'.($op->entity === 'deal' ? 'pipeline' : $op->entity.'s'));
        }
        if ($op->total > self::INLINE_LIMIT) {
            Notifier::notifyAlways($op->created_by, 'lead', 'Your bulk change to '.number_format(count($snapshot))." {$op->entity}s is done", '/'.$op->entity.'s');
        }
    }

    public function undo(BulkOperation $op): int
    {
        if ($op->status !== 'completed' || $op->undone_at !== null || $op->finished_at === null || $op->finished_at->lt(now()->subHours(self::UNDO_HOURS))) {
            throw new ProblemException(409, 'bulk.undo_unavailable', 'This change can’t be undone any more.');
        }
        $class = self::modelClass($op->entity);
        /** @var array<int, mixed> $snapshot */
        $snapshot = json_decode((string) $op->snapshot, true) ?: [];
        DB::transaction(function () use ($op, $class, $snapshot): void {
            foreach (array_chunk(array_keys($snapshot), 500) as $chunk) {
                $query = $class::query()->whereIn('id', $chunk);
                if ($op->action === 'delete') {
                    $query->onlyTrashed();
                }
                foreach ($query->get() as $record) {
                    $before = $snapshot[$record->getKey()] ?? null;
                    match ($op->action) {
                        'update' => is_array($before) ? $record->forceFill($before)->save() : null,
                        'add_tag' => $before === true ? $record->tags()->detach(Tag::query()->where('name', $op->payload['tag'] ?? '')->pluck('id')) : null,
                        'remove_tag' => $before === true ? $record->addTagName((string) ($op->payload['tag'] ?? '')) : null,
                        'delete' => $record->restore(),
                        default => null,
                    };
                }
            }
            $op->forceFill(['undone_at' => now(), 'status' => 'undone'])->save();
        });
        Audit::record("{$op->entity}s.bulk_undone", null, ['operation' => $op->ulid]);

        return count($snapshot);
    }

    /** Apply to one record and return what Undo needs. */
    private function apply(BulkOperation $op, Lead|Contact|Company|Deal $record): mixed
    {
        $payload = (array) $op->payload;
        switch ($op->action) {
            case 'update':
                $changes = array_intersect_key($payload['changes'] ?? [], array_flip(self::UPDATABLE[$op->entity]));
                if ($record instanceof Lead && $record->isConverted()) {
                    return null;
                }
                $before = $record->only(array_keys($changes));
                $record->fill($changes)->save();

                return $before;
            case 'add_tag':
                $had = $record->tags()->where('name', $payload['tag'])->exists();
                if (! $had) {
                    $record->addTagName((string) $payload['tag']);
                }

                return ! $had;
            case 'remove_tag':
                $ids = Tag::query()->where('name', $payload['tag'])->pluck('id');
                $had = $record->tags()->whereIn('tags.id', $ids)->exists();
                $record->tags()->detach($ids);

                return $had;
            case 'delete':
                $record->delete();

                return true;
        }

        return null;
    }

    /** @return class-string<Lead|Contact|Company|Deal> */
    public static function modelClass(string $entity): string
    {
        return ['lead' => Lead::class, 'contact' => Contact::class, 'company' => Company::class, 'deal' => Deal::class][$entity];
    }
}
