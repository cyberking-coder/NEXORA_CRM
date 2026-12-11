<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Middleware;

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\PersonalAccessToken;
use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\Tenancy;
use App\Support\Http\ProblemException;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the tenant for an authenticated request (G1).
 *
 * - API token: the tenant the token was issued in. Nothing in the request can change it.
 * - Browser session: the tenant chosen at sign-in or with POST /me/switch-tenant, kept in the
 *   server-side session (never a header or parameter the client controls).
 *
 * The user must hold an active membership there and the tenant must be usable.
 */
final class ResolveTenant
{
    public const SESSION_KEY = 'tenant_id';

    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * @param  string  $mode  `required` (default) or `optional`: optional lets account routes such
     *                        as GET /me run for people with no usable business, so the app can
     *                        explain why instead of failing.
     */
    public function handle(Request $request, Closure $next, string $mode = 'required'): Response
    {
        $optional = $mode === 'optional';
        $user = $request->user();
        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        $token = $user->currentAccessToken();
        $fromToken = $token instanceof PersonalAccessToken;

        if ($fromToken) {
            $tenantId = $token->tenant_id;
        } else {
            $stored = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;
            $tenantId = is_int($stored) ? $stored : $user->last_tenant_id;
        }

        $membership = $this->membership($user, $tenantId);
        if ($membership === null && ! $fromToken) {
            // The remembered business is gone; fall back to any active membership.
            $membership = $this->membership($user, null);
        }

        if ($membership === null) {
            if ($optional) {
                $this->tenancy->set(null);

                return $next($request);
            }
            throw new ProblemException(403, 'tenant.no_access', 'You don’t have access to this business.', 'Ask an Owner or Admin to invite you, or switch to another business.');
        }

        /** @var Tenant|null $tenant */
        $tenant = Tenant::query()->with('plan')->find($membership->tenant_id);
        if ($tenant === null) {
            throw new ProblemException(403, 'tenant.no_access', 'You don’t have access to this business.');
        }

        if (! $tenant->isUsable() && ! $optional) {
            $code = $tenant->status === Tenant::STATUS_SUSPENDED ? 'tenant.suspended' : 'tenant.cancelled';
            throw new ProblemException(403, $code, 'This business account is '.$tenant->status.'.', 'Contact NEXORA support to restore access.');
        }

        $this->tenancy->set($tenant);
        if (! $fromToken && $request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $tenant->getKey());
        }

        return $next($request);
    }

    private function membership(User $user, ?int $tenantId): ?Membership
    {
        $query = $user->memberships()->where('status', Membership::STATUS_ACTIVE);
        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        } else {
            $query->orderBy('joined_at');
        }

        /** @var Membership|null */
        return $query->first();
    }
}
