<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Ops\FailedJobAlert;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Fail loudly on lazy loading, silently discarded attributes and missing attributes
        // outside production, so N+1 queries and typos surface in tests.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Destructive commands (migrate:fresh, db:wipe) are refused in production.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        $this->configureRateLimits();

        Event::listen(JobFailed::class, FailedJobAlert::class);

        // API docs: open in local and staging (API_DOCS_ENABLED), closed in production.
        Gate::define('viewApiDocs', fn ($user = null) => (bool) config('services.api_docs.enabled'));
        // Pulse: local only until the super-admin guard exists (Phase 2, D-014).
        Gate::define('viewPulse', fn ($user = null) => $this->app->environment('local'));
    }

    /** Spec §4: 120/min per user, 600/min per tenant API token, 30/min on auth routes. */
    private function configureRateLimits(): void
    {
        RateLimiter::for('api', function (Request $request) {
            $user = $request->user();
            $token = $user?->currentAccessToken();
            // Personal access tokens (public API, n8n) share the tenant-token budget.
            if ($token instanceof PersonalAccessToken) {
                return Limit::perMinute(600)->by('token:'.$token->getKey());
            }

            return Limit::perMinute(120)->by($user ? 'user:'.$user->getAuthIdentifier() : 'ip:'.$request->ip());
        });

        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(30)->by('ip:'.$request->ip()));
    }
}
