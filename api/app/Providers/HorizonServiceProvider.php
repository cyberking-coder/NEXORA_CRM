<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        // Long-wait alerts (queue backed up). Failed jobs alert separately, see FailedJobAlert.
        if ($mail = config('ops.alert_email')) {
            Horizon::routeMailNotificationsTo($mail);
        }
        if ($slack = config('ops.slack_webhook_url')) {
            Horizon::routeSlackNotificationsTo($slack);
        }
    }

    /**
     * Horizon is open in the local environment only. Elsewhere it is closed until the
     * super-admin guard exists (Phase 2, D-014), which will grant access to platform admins.
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', fn ($user = null) => false);
    }
}
