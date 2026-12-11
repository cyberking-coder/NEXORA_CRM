<?php

declare(strict_types=1);

namespace App\Modules\Identity\Providers;

use App\Modules\Identity\Console\CreateAdmin;
use App\Modules\Identity\Console\SyncPermissions;
use App\Modules\Identity\Console\WritePermissionsDoc;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\Viewer;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\PersonalAccessToken;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\CurrentViewer;
use App\Modules\Identity\Support\Roles;
use App\Modules\Identity\Support\TenantMembers;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\PlanLimits;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\Sanctum;

final class IdentityServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Roles::class);
        $this->app->scoped(Viewer::class, CurrentViewer::class);
        $this->app->scoped(Members::class, TenantMembers::class);
    }

    public function boot(): void
    {
        parent::boot();

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // Every catalog permission is a Gate ability, so policies and @can use the same
        // effective check as the `allowed:` middleware (role ∩ token abilities).
        Gate::before(function ($user, string $ability) {
            if ($user instanceof User && in_array($ability, app(Roles::class)->catalog(), true)) {
                return $user->allows($ability);
            }

            return null;
        });

        $limits = $this->app->make(PlanLimits::class);
        // Seats: active and suspended members plus open invitations.
        $limits->registerCounter('users', fn (Tenant $tenant) => Membership::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->count()
            + Invitation::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->count());
        $limits->registerCounter('api_tokens', fn (Tenant $tenant) => PersonalAccessToken::query()->where('tenant_id', $tenant->id)->count());

        if ($this->app->runningInConsole()) {
            $this->commands([CreateAdmin::class, SyncPermissions::class, WritePermissionsDoc::class]);
        }
    }
}
