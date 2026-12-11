<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Admin;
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
     * Horizon is open in the local environment (Horizon's own rule) and otherwise only to NEXORA
     * staff signed in to the admin panel who passed two-factor (D-014).
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', fn ($user = null) => Admin::current() !== null);
    }
}
