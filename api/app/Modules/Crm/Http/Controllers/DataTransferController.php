<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Actions\BulkChanges;
use App\Modules\Crm\Actions\ExportRecords;
use App\Modules\Crm\Actions\ImportRecords;
use App\Modules\Crm\Http\Presenters\CrmPresenter;
use App\Modules\Crm\Jobs\RunBulkOperation;
use App\Modules\Crm\Jobs\RunExport;
use App\Modules\Crm\Jobs\RunImport;
use App\Modules\Crm\Models\BulkOperation;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\Export;
use App\Modules\Crm\Models\File;
use App\Modules\Crm\Models\Import;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Support\Files;
use App\Modules\Crm\Support\People;
use App\Modules\Identity\Contracts\Viewer;
use App\Support\Http\ProblemException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Imports, exports and bulk changes: the long-running work on many records. */
final class DataTransferController
{
    /** Who may import / export each entity (companies follow contacts). */
    public const PERMISSIONS = [
        'lead' => ['import' => 'leads.import', 'export' => 'leads.export', 'update' => 'leads.update', 'delete' => 'leads.delete'],
        'contact' => ['import' => 'contacts.import', 'export' => 'contacts.export', 'update' => 'contacts.update', 'delete' => 'contacts.delete'],
        'company' => ['import' => 'contacts.import', 'export' => 'contacts.export', 'update' => 'companies.update', 'delete' => 'companies.delete'],
        'deal' => ['import' => null, 'export' => 'deals.export', 'update' => 'deals.update', 'delete' => 'deals.delete'],
    ];

    public function __construct(private readonly Viewer $viewer, private readonly Files $files, private readonly People $people) {}

    // ── Imports ─────────────────────────────────────────────────────────────────────────

    public function imports(): JsonResponse
    {
        $items = Import::query()->where('created_by', $this->viewer->id())->latest()->limit(20)->get();

        return new JsonResponse(['data' => $items->map(fn (Import $i) => $this->import($i))->values()]);
    }

    /** Step 1: the uploaded file (purpose "import", verified) → headers, sample, suggested mapping. */
    public function createImport(Request $request, ImportRecords $importer): JsonResponse
    {
        $data = $request->validate(['entity' => ['required', Rule::in(Import::ENTITIES)], 'file_id' => ['required', 'string', 'size:26']]);
        $this->authorize($data['entity'], 'import');
        $file = File::query()->where('ulid', $data['file_id'])->where('uploaded_by', $this->viewer->id())->where('purpose', 'import')->firstOrFail();
        if ($file->status !== 'ready') {
            throw new ProblemException(409, 'files.not_ready', $file->status === 'rejected' ? 'This file was refused: '.$file->reject_reason : 'The file is still being checked.', 'Try again in a moment.');
        }
        $import = Import::query()->create(['entity' => $data['entity'], 'file_id' => $file->id, 'status' => 'uploaded', 'created_by' => $this->viewer->id()]);
        $importer->inspect($import->setRelation('file', $file));

        return new JsonResponse(['data' => $this->import($import->refresh()) + ['fields' => $importer->fields($import->entity)]], 201);
    }

    public function showImport(string $import, ImportRecords $importer): JsonResponse
    {
        $record = $this->ownImport($import);

        return new JsonResponse(['data' => $this->import($record) + ['fields' => $importer->fields($record->entity)]]);
    }

    /** Steps 2–3: save the mapping and duplicate rule, and count what would happen. */
    public function previewImport(Request $request, string $import, ImportRecords $importer): JsonResponse
    {
        $record = $this->ownImport($import);
        if ($record->status !== 'uploaded') {
            throw new ProblemException(409, 'imports.started', 'This import has already started.');
        }
        $data = $request->validate([
            'mapping' => ['required', 'array'],
            'mapping.*' => ['nullable', 'string', 'max:60'],
            'duplicate_policy' => ['required', Rule::in(['skip', 'update', 'create'])],
        ]);
        $stats = $importer->preview($record, $data['mapping'], $data['duplicate_policy']);
        $record->forceFill(['mapping' => $data['mapping'], 'duplicate_policy' => $data['duplicate_policy'], 'previewed_at' => now()])->save();

        return new JsonResponse(['data' => $this->import($record) + ['preview' => $stats]]);
    }

    /** Step 4: run it in the queue. */
    public function startImport(string $import): JsonResponse
    {
        $record = $this->ownImport($import);
        if ($record->status !== 'uploaded' || $record->previewed_at === null) {
            throw new ProblemException(409, 'imports.not_ready', 'Map the columns and preview the import first.');
        }
        if (Import::query()->whereIn('status', ['queued', 'running'])->exists()) {
            throw new ProblemException(409, 'imports.busy', 'Another import is running for this business.', 'Start this one when it finishes.');
        }
        $record->forceFill(['status' => 'queued'])->save();
        RunImport::dispatch($record->id);

        return new JsonResponse(['data' => $this->import($record->refresh())], 202);
    }

    public function undoImport(string $import, ImportRecords $importer): JsonResponse
    {
        $record = $this->ownImport($import);
        $this->authorize($record->entity, 'delete');
        $removed = $importer->undo($record);

        return new JsonResponse(['data' => $this->import($record->refresh()) + ['removed' => $removed]]);
    }

    public function importReport(string $import): JsonResponse
    {
        $record = $this->ownImport($import);
        $file = $record->report_file_id === null ? null : File::query()->find($record->report_file_id);
        if ($file === null) {
            throw new ProblemException(404, 'imports.no_report', 'Every row was imported: there is no problem report.');
        }

        return new JsonResponse(['data' => $this->files->downloadUrl($file)]);
    }

    /** A CSV with the right column names to fill in. */
    public function template(string $entity, ImportRecords $importer): StreamedResponse
    {
        if (! in_array($entity, Import::ENTITIES, true)) {
            abort(404);
        }
        $this->authorize($entity, 'import');
        $columns = array_values(array_map(static fn (array $f) => $f['label'], $importer->fields($entity)));
        $columns = array_values(array_filter($columns, static fn (string $c) => $c !== 'Full name'));

        return response()->streamDownload(function () use ($columns): void {
            echo "\xEF\xBB\xBF".implode(',', array_map(static fn (string $c) => '"'.str_replace('"', '""', $c).'"', $columns))."\r\n";
        }, "nexora-{$entity}s-template.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ── Exports ─────────────────────────────────────────────────────────────────────────

    /** The rows the person sees now (filters, visibility), written in the queue. */
    public function createExport(Request $request): JsonResponse
    {
        $data = $request->validate(['entity' => ['required', Rule::in(array_keys(self::PERMISSIONS))], 'format' => ['required', Rule::in(['csv', 'xlsx'])], 'ids' => ['nullable', 'array', 'max:1000'], 'ids.*' => ['string', 'size:26']]);
        $this->authorize($data['entity'], 'export');
        // No ids: everything the list shows with its current filters.
        $ids = $this->selection($request, $data['entity'], ExportRecords::MAX_ROWS, empty($data['ids']));
        $export = Export::query()->create([
            'entity' => $data['entity'],
            'format' => $data['format'],
            'query' => ['ids' => $ids, 'filter' => $request->input('filter'), 'q' => $request->input('q')],
            'status' => 'queued',
            'created_by' => $this->viewer->id(),
        ]);
        RunExport::dispatch($export->id);

        return new JsonResponse(['data' => $this->export($export->refresh())], 202);
    }

    public function exports(): JsonResponse
    {
        $items = Export::query()->where('created_by', $this->viewer->id())->latest()->limit(20)->get();

        return new JsonResponse(['data' => $items->map(fn (Export $e) => $this->export($e))->values()]);
    }

    public function downloadExport(string $export): JsonResponse
    {
        $record = Export::query()->where('ulid', $export)->where('created_by', $this->viewer->id())->firstOrFail();
        $file = $record->file_id === null ? null : File::query()->find($record->file_id);
        if ($record->status !== 'completed' || $file === null || ($record->expires_at !== null && $record->expires_at->isPast())) {
            throw new ProblemException(409, 'exports.unavailable', $record->status === 'completed' ? 'This export has expired. Export again.' : 'This export isn’t ready yet.');
        }

        return new JsonResponse(['data' => $this->files->downloadUrl($file)]);
    }

    // ── Bulk changes ────────────────────────────────────────────────────────────────────

    /**
     * Selected ids, or "all matching" the list's current filters (select_all). Up to 500 rows
     * change at once; more run in the queue (poll GET bulk/{id}). Every change can be undone.
     */
    public function bulk(Request $request, BulkChanges $changes): JsonResponse
    {
        $data = $request->validate([
            'entity' => ['required', Rule::in(array_keys(self::PERMISSIONS))],
            'action' => ['required', Rule::in(['update', 'add_tag', 'remove_tag', 'delete'])],
            'ids' => ['required_without:select_all', 'array', 'max:1000'],
            'ids.*' => ['string', 'size:26'],
            'select_all' => ['sometimes', 'accepted'],
            'changes' => ['required_if:action,update', 'array'],
            'tag' => ['required_if:action,add_tag', 'required_if:action,remove_tag', 'nullable', 'string', 'max:40'],
        ]);
        $this->authorize($data['entity'], $data['action'] === 'delete' ? 'delete' : 'update');

        $payload = [];
        if ($data['action'] === 'update') {
            $payload['changes'] = $this->bulkChanges($data['entity'], (array) $data['changes']);
        }
        if (isset($data['tag'])) {
            $payload['tag'] = trim($data['tag']);
        }
        $ids = $this->selection($request, $data['entity'], BulkChanges::MAX_ROWS);
        if ($ids === []) {
            throw ValidationException::withMessages(['ids' => ['Select at least one record.']]);
        }
        $op = BulkOperation::query()->create([
            'entity' => $data['entity'],
            'action' => $data['action'],
            'payload' => $payload,
            'query' => ['ids' => $ids],
            'status' => 'queued',
            'total' => count($ids),
            'created_by' => $this->viewer->id(),
        ]);
        if (count($ids) <= BulkChanges::INLINE_LIMIT) {
            $changes->run($op);

            return new JsonResponse(['data' => $this->operation($op->refresh())]);
        }
        RunBulkOperation::dispatch($op->id);

        return new JsonResponse(['data' => $this->operation($op->refresh())], 202);
    }

    public function showBulk(string $operation): JsonResponse
    {
        return new JsonResponse(['data' => $this->operation($this->ownOperation($operation))]);
    }

    public function undoBulk(string $operation, BulkChanges $changes): JsonResponse
    {
        $op = $this->ownOperation($operation);
        $changes->undo($op);

        return new JsonResponse(['data' => $this->operation($op->refresh())]);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────

    /**
     * Internal ids from ids[] or, with select_all, from the list controller's own filters
     * (so "all N matching" is exactly what the table shows, visibility included).
     *
     * @return list<int>
     */
    private function selection(Request $request, string $entity, int $max, bool $all = false): array
    {
        $controller = app([
            'lead' => LeadController::class,
            'contact' => ContactController::class,
            'company' => CompanyController::class,
            'deal' => DealController::class,
        ][$entity]);
        /** @var Builder<Model> $query */
        $query = $controller->filtered($request);
        $table = $query->getModel()->getTable();
        if (! $all && ! $request->boolean('select_all')) {
            $query->whereIn("{$table}.ulid", (array) $request->input('ids', []));
        }
        $ids = array_values($query->toBase()->limit($max + 1)->pluck("{$table}.id")->map(fn ($id) => (int) $id)->all());
        if (count($ids) > $max) {
            throw new ProblemException(422, 'bulk.too_many', 'That’s more than '.number_format($max).' records.', 'Narrow the filters and try again.');
        }

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function bulkChanges(string $entity, array $changes): array
    {
        $allowed = BulkChanges::UPDATABLE[$entity];
        $public = array_map(static fn (string $f) => $f === 'owner_id' ? 'owner_id' : $f, $allowed);
        $unknown = array_diff(array_keys($changes), $public);
        if ($unknown !== [] || $changes === []) {
            throw ValidationException::withMessages(['changes' => ['You can change: '.implode(', ', $public).'.']]);
        }
        $rules = [
            'owner_id' => ['sometimes', 'string', 'size:26'],
            'status' => ['sometimes', Rule::in($entity === 'lead' ? ['New', 'Attempted', 'Contacted', 'Qualified'] : Contact::STATUSES)],
            'source' => ['sometimes', Rule::in(Lead::SOURCES)],
            'lifecycle' => ['sometimes', Rule::in(Contact::LIFECYCLES)],
            'priority' => ['sometimes', Rule::in(Deal::PRIORITIES)],
            'forecast_category' => ['sometimes', Rule::in(['pipeline', 'best_case', 'commit'])],
        ];
        $valid = validator($changes, array_intersect_key($rules, $changes))->validate();
        if (isset($valid['owner_id'])) {
            $valid['owner_id'] = $this->people->idOrFail($valid['owner_id'], 'changes.owner_id');
        }

        return $valid;
    }

    private function authorize(string $entity, string $action): void
    {
        $permission = self::PERMISSIONS[$entity][$action] ?? null;
        if ($permission === null || ! $this->viewer->can($permission)) {
            throw new ProblemException(403, 'auth.forbidden', 'You don’t have permission to do that.');
        }
    }

    private function ownImport(string $ulid): Import
    {
        return Import::query()->where('ulid', $ulid)->where('created_by', $this->viewer->id())->firstOrFail();
    }

    private function ownOperation(string $ulid): BulkOperation
    {
        return BulkOperation::query()->where('ulid', $ulid)->where('created_by', $this->viewer->id())->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function import(Import $i): array
    {
        return [
            'id' => $i->ulid,
            'entity' => $i->entity,
            'status' => $i->status,
            'columns' => $i->headers['columns'] ?? [],
            'sample' => $i->headers['sample'] ?? [],
            'mapping' => $i->mapping,
            'duplicate_policy' => $i->duplicate_policy,
            'total_rows' => $i->total_rows,
            'processed_rows' => $i->processed_rows,
            'created' => $i->created_count,
            'updated' => $i->updated_count,
            'skipped' => $i->skipped_count,
            'failed' => $i->failed_count,
            'has_report' => $i->report_file_id !== null,
            'error' => $i->error,
            'can_undo' => $i->status === 'completed' && $i->finished_at !== null && $i->finished_at->gt(now()->subHours(ImportRecords::UNDO_HOURS)),
            'started_at' => CrmPresenter::time($i->started_at),
            'finished_at' => CrmPresenter::time($i->finished_at),
            'created_at' => CrmPresenter::time($i->created_at),
        ];
    }

    /** @return array<string, mixed> */
    private function export(Export $e): array
    {
        return [
            'id' => $e->ulid,
            'entity' => $e->entity,
            'format' => $e->format,
            'status' => $e->status,
            'rows' => $e->status === 'completed' ? $e->row_count : count((array) ($e->query['ids'] ?? [])),
            'error' => $e->error,
            'expires_at' => CrmPresenter::time($e->expires_at),
            'created_at' => CrmPresenter::time($e->created_at),
        ];
    }

    /** @return array<string, mixed> */
    private function operation(BulkOperation $op): array
    {
        return [
            'id' => $op->ulid,
            'entity' => $op->entity,
            'action' => $op->action,
            'status' => $op->status,
            'total' => $op->total,
            'processed' => $op->processed,
            'can_undo' => $op->status === 'completed' && $op->finished_at !== null && $op->finished_at->gt(now()->subHours(BulkChanges::UNDO_HOURS)),
            'created_at' => CrmPresenter::time($op->created_at),
        ];
    }
}
