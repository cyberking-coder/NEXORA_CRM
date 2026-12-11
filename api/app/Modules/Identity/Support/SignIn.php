<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\Http\Middleware\ResolveTenant;
use App\Support\Audit\Audit;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The shared end of every sign-in method (password, email code, Google, invitation):
 * two-factor challenge if enabled, then a fresh session (D-034).
 */
final class SignIn
{
    public const PENDING_KEY = 'auth.pending';

    private const PENDING_MINUTES = 5;

    public function __construct(private readonly SessionRegistry $sessions) {}

    /**
     * @return array{status: string}
     */
    public function attempt(Request $request, User $user, string $method): array
    {
        if ($user->hasTwoFactor()) {
            $request->session()->regenerate();
            $request->session()->put(self::PENDING_KEY, [
                'user_id' => $user->getKey(),
                'method' => $method,
                'expires_at' => CarbonImmutable::now()->addMinutes(self::PENDING_MINUTES)->getTimestamp(),
            ]);

            return ['status' => 'two_factor_required'];
        }

        $this->complete($request, $user, $method);

        return ['status' => 'authenticated'];
    }

    /** The user waiting for a two-factor code in this session, or a problem. */
    public function pendingUser(Request $request): User
    {
        /** @var array{user_id: int, method: string, expires_at: int}|null $pending */
        $pending = $request->session()->get(self::PENDING_KEY);
        $user = $pending === null || $pending['expires_at'] < now()->getTimestamp() ? null : User::query()->find($pending['user_id']);

        if (! $user instanceof User) {
            $request->session()->forget(self::PENDING_KEY);
            throw new ProblemException(401, 'auth.two_factor_expired', 'Your sign-in timed out.', 'Sign in again.');
        }

        return $user;
    }

    public function pendingMethod(Request $request): string
    {
        $pending = $request->session()->get(self::PENDING_KEY);

        return is_array($pending) && is_string($pending['method'] ?? null) ? $pending['method'] : 'password';
    }

    public function complete(Request $request, User $user, string $method): void
    {
        $request->session()->forget(self::PENDING_KEY);
        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        $tenantId = $this->initialTenant($user);
        if ($tenantId !== null) {
            $request->session()->put(ResolveTenant::SESSION_KEY, $tenantId);
        }

        $user->forceFill(['last_login_at' => now(), 'last_tenant_id' => $tenantId ?? $user->last_tenant_id])->save();
        $this->sessions->start($request, $user, $tenantId);
        RateLimiter::clear(self::lockoutKey($user->email));

        Audit::record('auth.login', $user, ['method' => $method], $user, $tenantId);
    }

    public static function lockoutKey(string $email): string
    {
        return 'login-failures:'.hash('sha256', mb_strtolower(trim($email)));
    }

    private function initialTenant(User $user): ?int
    {
        $active = $user->memberships()->where('status', Membership::STATUS_ACTIVE);
        if ($user->last_tenant_id !== null && (clone $active)->where('tenant_id', $user->last_tenant_id)->exists()) {
            return $user->last_tenant_id;
        }

        $first = $active->orderBy('joined_at')->value('tenant_id');

        return $first === null ? null : (int) $first;
    }
}
