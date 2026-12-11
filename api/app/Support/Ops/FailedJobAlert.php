<?php

declare(strict_types=1);

namespace App\Support\Ops;

use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Alerts the operations team when a queued job fails for good (all retries used). The job stays
 * in failed_jobs, where Horizon (and in Phase 2 the admin dead-letter list) can retry it.
 */
final class FailedJobAlert
{
    public function handle(JobFailed $event): void
    {
        $job = $event->job->resolveName();
        $context = [
            'job' => $job,
            'queue' => $event->job->getQueue(),
            'connection' => $event->connectionName,
            'job_id' => $event->job->uuid(),
            'error' => $event->exception->getMessage(),
        ];
        Log::critical('Queued job failed', $context);

        $windowKey = 'ops:failed-job-alert:'.sha1($job);
        if (! Cache::add($windowKey, true, now()->addMinutes((int) config('ops.alert_throttle_minutes')))) {
            return;
        }

        $text = sprintf('[%s] Job %s failed on queue %s: %s', config('app.env'), $job, $context['queue'], $context['error']);

        try {
            if ($url = config('ops.slack_webhook_url')) {
                Http::timeout(5)->post((string) $url, ['text' => $text]);
            }
            if ($email = config('ops.alert_email')) {
                Mail::raw($text, fn ($m) => $m->to((string) $email)->subject('NEXORA: job failed'));
            }
        } catch (Throwable $e) {
            Log::error('Could not send the failed-job alert', ['error' => $e->getMessage()]);
        }
    }
}
