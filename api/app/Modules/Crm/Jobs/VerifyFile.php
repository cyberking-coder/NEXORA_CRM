<?php

declare(strict_types=1);

namespace App\Modules\Crm\Jobs;

use App\Modules\Crm\Models\File;
use App\Modules\Crm\Support\Files;
use App\Modules\Crm\Support\VirusScanner;
use finfo;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Checks an uploaded file before it can be used (D-027): the real type from its bytes must
 * match its extension, and ClamAV must call it clean. With no scanner configured the file is
 * marked not_configured, and refused when files.scan_required is on.
 */
final class VerifyFile implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public int $fileId)
    {
        $this->onQueue('default');
    }

    public function handle(Files $files, VirusScanner $scanner): void
    {
        $file = File::query()->find($this->fileId);
        if ($file === null || $file->status !== 'verifying') {
            return;
        }
        $disk = Files::filesystem($file);

        $head = $disk->get($file->path);
        if ($head === null) {
            $files->reject($file, 'The upload is missing.');

            return;
        }
        $detected = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer(substr($head, 0, 65536));
        $extension = strtolower(pathinfo($file->path, PATHINFO_EXTENSION));
        $allowed = config("files.types.{$extension}", []);
        if (! in_array($detected, $allowed, true)) {
            $files->reject($file, "The file’s content ({$detected}) doesn’t match .{$extension}.");

            return;
        }

        $scan = 'not_configured';
        if ($scanner->configured()) {
            $stream = $disk->readStream($file->path);
            if ($stream === null) {
                $files->reject($file, 'The upload is missing.');

                return;
            }
            try {
                $result = $scanner->scan($stream);
                $scan = $result['clean'] ? 'clean' : 'infected';
                if (! $result['clean']) {
                    $file->forceFill(['scan_status' => 'infected', 'detected_mime' => $detected])->save();
                    $files->reject($file, 'A virus was found in this file.');
                    Log::warning('files.infected', ['file' => $file->ulid, 'signature' => $result['signature']]);

                    return;
                }
            } catch (Throwable $e) {
                Log::error('files.scan_failed', ['file' => $file->ulid, 'error' => $e->getMessage()]);
                if ($this->attempts() < $this->tries) {
                    $this->release($this->backoff);

                    return;
                }
                $scan = 'error';
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }

        $file->forceFill(['detected_mime' => $detected, 'scan_status' => $scan, 'sha256' => hash('sha256', $head)])->save();
        if ($scan !== 'clean' && config('files.scan_required')) {
            $files->reject($file, $scan === 'error' ? 'The virus scan failed. Upload the file again.' : 'Virus scanning is awaiting configuration, so files can’t be accepted yet.');

            return;
        }
        $file->forceFill(['status' => 'ready'])->save();
    }
}
