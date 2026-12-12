<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Http\Presenters\CrmPresenter;
use App\Modules\Crm\Models\Document;
use App\Modules\Crm\Models\File;
use App\Modules\Crm\Support\Files;
use App\Modules\Crm\Support\Records;
use App\Modules\Crm\Support\Timeline;
use App\Modules\Identity\Contracts\Viewer;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Uploads (presign → PUT → confirm), documents on records, and signed downloads (D-027). */
final class FileController
{
    public function __construct(
        private readonly Files $files,
        private readonly Records $records,
        private readonly Viewer $viewer,
        private readonly CrmPresenter $present,
    ) {}

    public function presign(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'size' => ['required', 'integer', 'min:1'],
            'mime' => ['required', 'string', 'max:120'],
            'purpose' => ['required', Rule::in(array_keys(config('files.purposes')))],
        ]);
        $result = $this->files->presign($data['name'], (int) $data['size'], $data['mime'], $data['purpose'], $this->viewer->id());

        return new JsonResponse(['data' => ['file' => $this->file($result['file']), 'upload' => $result['upload']]], 201);
    }

    public function confirm(string $file): JsonResponse
    {
        return new JsonResponse(['data' => $this->file($this->files->confirm($this->own($file)))]);
    }

    public function show(string $file): JsonResponse
    {
        return new JsonResponse(['data' => $this->file($this->readable($file))]);
    }

    /** A 10-minute download link. */
    public function download(string $file): JsonResponse
    {
        return new JsonResponse(['data' => $this->files->downloadUrl($this->readable($file))]);
    }

    /** Attach uploaded files to a lead, contact, company or deal. */
    public function attach(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', Rule::in(['lead', 'contact', 'company', 'deal'])],
            'id' => ['required', 'string', 'size:26'],
            'file_ids' => ['required', 'array', 'min:1', 'max:10'],
            'file_ids.*' => ['string', 'size:26', 'distinct'],
        ]);
        $subject = $this->records->find(Records::TYPES[$data['subject']], $data['id']);
        $files = array_map(fn (string $id) => $this->own($id), $data['file_ids']);

        $documents = DB::transaction(function () use ($files, $subject, $data): array {
            $out = [];
            foreach ($files as $file) {
                if ($file->purpose !== 'document' || $file->status === 'rejected') {
                    throw ValidationException::withMessages(['file_ids' => ["“{$file->name}” can’t be attached: ".($file->reject_reason ?? 'not a document upload.')]]);
                }
                $out[] = Document::query()->firstOrCreate(
                    ['file_id' => $file->id, 'documentable_type' => $data['subject'], 'documentable_id' => $subject->getKey()],
                    ['uploaded_by' => $this->viewer->id()],
                );
            }
            Timeline::log('system', count($out) === 1 ? "Document added: {$files[0]->name}" : count($out).' documents added', [$data['subject'].'_id' => $subject->getKey()]);

            return $out;
        });

        return new JsonResponse(['data' => array_map(fn (Document $d) => $this->present->document($d->load('file')), $documents)], 201);
    }

    public function detach(string $document): Response
    {
        $doc = Document::query()->with('file')->where('ulid', $document)->firstOrFail();
        // Visible through its record, like everything else.
        if (! $this->records->visible(Records::TYPES[$doc->documentable_type])->whereKey($doc->documentable_id)->exists()) {
            throw (new ModelNotFoundException)->setModel(Document::class);
        }
        $doc->delete();

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function file(File $file): array
    {
        return [
            'id' => $file->ulid,
            'name' => $file->name,
            'size' => $file->size,
            'purpose' => $file->purpose,
            'status' => $file->status,
            'scan_status' => $file->scan_status,
            'reject_reason' => $file->reject_reason,
            'mime' => $file->detected_mime ?? $file->declared_mime,
            'created_at' => CrmPresenter::time($file->created_at),
        ];
    }

    /** A file the viewer uploaded (uploads in progress are private to their uploader). */
    private function own(string $ulid): File
    {
        return File::query()->where('ulid', $ulid)->where('uploaded_by', $this->viewer->id())->first()
            ?? throw (new ModelNotFoundException)->setModel(File::class);
    }

    /** Their own upload, or a document on a record they can see. */
    private function readable(string $ulid): File
    {
        $file = File::query()->where('ulid', $ulid)->first() ?? throw (new ModelNotFoundException)->setModel(File::class);
        if ($file->uploaded_by === $this->viewer->id()) {
            return $file;
        }
        foreach (Document::query()->where('file_id', $file->id)->get() as $doc) {
            $class = Records::TYPES[$doc->documentable_type] ?? null;
            if ($class !== null && $this->records->visible($class)->whereKey($doc->documentable_id)->exists()) {
                return $file;
            }
        }
        throw (new ModelNotFoundException)->setModel(File::class);
    }
}
