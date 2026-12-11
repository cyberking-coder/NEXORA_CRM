<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Admin;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\PersonalAccessToken;
use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\Models\Team;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Ops\FailedJobAlert;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

final class AppServiceProvider extends ServiceProvider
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

        // Polymorphic columns store short stable names, never PHP class names.
        Relation::enforceMorphMap([
            'user' => User::class,
            'admin' => Admin::class,
            'tenant' => Tenant::class,
            'team' => Team::class,
            'membership' => Membership::class,
            'invitation' => Invitation::class,
            'api_token' => PersonalAccessToken::class,
        ]);

        // Passwords: at least 10 characters; outside local and tests also checked against
        // known breaches (k-anonymity range query, the password never leaves the server).
        Password::defaults(function () {
            $rule = Password::min(10)->max(128);

            return $this->app->environment(['production', 'staging']) ? $rule->uncompromised() : $rule;
        });

        $this->configureRateLimits();

        Event::listen(JobFailed::class, FailedJobAlert::class);

        // API docs: open in local and staging (API_DOCS_ENABLED), closed in production.
        Gate::define('viewApiDocs', fn ($user = null) => (bool) config('services.api_docs.enabled'));
        // Horizon and Pulse: NEXORA staff signed in to the admin panel with two-factor (D-014).
        Gate::define('viewPulse', fn ($user = null) => Admin::current() !== null || $this->app->environment('local'));
    }

    /** Spec §4: 120/min per user, 600/min per tenant API token, 30/min on auth routes. */
    private function configureRateLimits(): void
    {
        RateLimiter::for('api', function (Request $request) {
            $user = $request->user();
            $token = $user instanceof User ? $user->currentAccessToken() : null;
            // Personal access tokens (public API, n8n) share the tenant-token budget.
            if ($token instanceof PersonalAccessToken) {
                return Limit::perMinute(600)->by('token:'.$token->getKey());
            }

            return Limit::perMinute(120)->by($user ? 'user:'.$user->getAuthIdentifier() : 'ip:'.$request->ip());
        });

        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(30)->by('ip:'.$request->ip()));
        // Typing in search boxes and pickers: generous, per person.
        RateLimiter::for('search', fn (Request $request) => Limit::perMinute(240)->by('search:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        // Presigned uploads: enough for a batch of documents, not for filling the bucket.
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(60)->by('uploads:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}
