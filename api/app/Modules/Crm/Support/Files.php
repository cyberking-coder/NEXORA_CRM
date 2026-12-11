<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

use App\Modules\Crm\Jobs\VerifyFile;
use App\Modules\Crm\Models\File;
use App\Modules\Tenancy\Support\PlanLimits;
use App\Modules\Tenancy\Support\Tenancy;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Presigned uploads to the private bucket and signed downloads (D-027). Nothing is served
 * from the bucket until VerifyFile has checked it.
 */
final class Files
{
    public function __construct(private readonly Tenancy $tenancy, private readonly PlanLimits $limits) {}

    public function disk(): FilesystemAdapter
    {
        /** @var FilesystemAdapter */
        return Storage::disk((string) config('files.disk'));
    }

    /** @return array{file: File, upload: array{url: string, method: string, headers: array<string, mixed>, expires_at: string}} */
    public function presign(string $name, int $size, string $mime, string $purpose, ?int $userId): array
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $allowed = config("files.purposes.{$purpose}", []);
        if (! in_array($extension, $allowed, true)) {
            throw ValidationException::withMessages(['name' => ['Upload a '.strtoupper(implode(', ', array_unique($allowed))).' file.']]);
        }
        if ($size < 1 || $size > (int) config('files.max_bytes')) {
            throw ValidationException::withMessages(['size' => ['Files can be up to '.((int) config('files.max_bytes') / 1048576).' MB.']]);
        }
        $tenant = $this->tenancy->require();
        $this->limits->assertWithin($tenant, 'storage_mb', (int) ceil($size / 1048576));

        $file = File::query()->create([
            'purpose' => $purpose,
            'disk' => (string) config('files.disk'),
            'path' => '',
            'name' => Str::limit(trim(preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', $name) ?? 'file'), 180, ''),
            'declared_mime' => mb_substr($mime, 0, 120),
            'size' => $size,
            'status' => 'pending',
            'uploaded_by' => $userId,
            'expires_at' => now()->addMinutes((int) config('files.upload_ttl')),
        ]);
        // The key never contains the person's file name: no PII in object keys or logs.
        $file->forceFill(['path' => "tenants/{$tenant->ulid}/{$purpose}/{$file->ulid}.{$extension}"])->save();

        $expires = now()->addMinutes((int) config('files.upload_ttl'));
        $signed = $this->disk()->temporaryUploadUrl($file->path, $expires, ['ContentType' => $file->declared_mime]);

        return ['file' => $file, 'upload' => [
            'url' => $signed['url'],
            'method' => 'PUT',
            'headers' => $signed['headers'] + ['Content-Type' => $file->declared_mime],
            'expires_at' => $expires->toIso8601String(),
        ]];
    }

    /** The browser finished the PUT: check the object is there, then verify it in the queue. */
    public function confirm(File $file): File
    {
        if ($file->status !== 'pending') {
            return $file;
        }
        $disk = $this->disk();
        if (! $disk->exists($file->path)) {
            throw new ProblemException(409, 'files.not_uploaded', 'The upload hasn’t finished.', 'Upload the file, then confirm again.');
        }
        $actual = $disk->size($file->path);
        if ($actual !== $file->size) {
            $this->reject($file, 'The uploaded file isn’t the size that was announced.');

            return $file;
        }
        $file->forceFill(['status' => 'verifying', 'confirmed_at' => now(), 'expires_at' => null])->save();
        VerifyFile::dispatch($file->id);

        return $file->refresh();
    }

    /** @return array{url: string, expires_at: string} */
    public function downloadUrl(File $file): array
    {
        if ($file->status !== 'ready') {
            throw new ProblemException(409, 'files.not_ready', $file->status === 'rejected' ? 'This file was refused: '.$file->reject_reason : 'This file is still being checked.', 'Try again in a moment.');
        }
        $expires = now()->addMinutes((int) config('files.download_ttl'));
        $url = $this->disk()->temporaryUrl($file->path, $expires, [
            'ResponseContentDisposition' => 'attachment; filename="'.addcslashes(Str::ascii($file->name), '"\\').'"',
        ]);

        return ['url' => $url, 'expires_at' => $expires->toIso8601String()];
    }

    public function reject(File $file, string $reason): void
    {
        $file->forceFill(['status' => 'rejected', 'reject_reason' => mb_substr($reason, 0, 191)])->save();
        $this->disk()->delete($file->path);
    }

    public static function filesystem(File $file): Filesystem
    {
        return Storage::disk($file->disk);
    }
}
