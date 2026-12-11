<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Providers;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\PlanLimits;
use App\Modules\Tenancy\Support\Tenancy;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

final class TenancyServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        // One tenant context per request or job: scoped instances reset between them.
        $this->app->scoped(Tenancy::class);
        $this->app->singleton(PlanLimits::class);
    }

    public function boot(): void
    {
        parent::boot();

        // Jobs run as the tenant they were dispatched in (G1): the id rides in the payload.
        Queue::createPayloadUsing(fn () => ['tenant_id' => app(Tenancy::class)->id()]);

        // A job run inline (sync queue) restores the caller's tenant afterwards.
        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            $tenantId = $event->job->payload()['tenant_id'] ?? null;
            app(Tenancy::class)->enterJob(is_int($tenantId) ? Tenant::query()->find($tenantId) : null);
        });
        $leave = fn () => app(Tenancy::class)->leaveJob();
        Event::listen(JobProcessed::class, $leave);
        Event::listen(JobExceptionOccurred::class, $leave);
    }
}
