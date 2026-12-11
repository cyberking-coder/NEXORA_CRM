<?php

declare(strict_types=1);

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

final class AlwaysFailingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function handle(): void
    {
        throw new RuntimeException('provider down');
    }
}

it('alerts Slack once per job class within the throttle window', function () {
    config(['ops.slack_webhook_url' => 'https://hooks.slack.test/T/B/X', 'queue.default' => 'sync']);
    Http::fake();

    foreach (range(1, 3) as $_) {
        try {
            AlwaysFailingJob::dispatch();
        } catch (RuntimeException) {
            // the sync queue rethrows after firing JobFailed
        }
    }

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => str_contains((string) $request['text'], 'AlwaysFailingJob') && str_contains((string) $request['text'], 'provider down'));
});

it('only logs when no alert channel is configured', function () {
    config(['queue.default' => 'sync']);
    Http::fake();
    Mail::fake();

    try {
        AlwaysFailingJob::dispatch();
    } catch (RuntimeException) {
    }

    Http::assertNothingSent();
    Mail::assertNothingOutgoing();
});
