<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Models\PersonalAccessToken;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\SessionRegistry;
use App\Support\Http\ProblemException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * For browser sessions: ends sessions that were revoked from another device or passed the
 * 30-day absolute limit, and records last activity. Idle expiry (8 h) is the session lifetime.
 */
final class TrackSession
{
    public function __construct(private readonly SessionRegistry $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && $request->hasSession() && ! $user->currentAccessToken() instanceof PersonalAccessToken) {
            if (! $this->sessions->touch($request, $user)) {
                $this->sessions->forget($request);
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                throw new ProblemException(401, 'auth.session_expired', 'Your session has ended.', 'Sign in again to continue.');
            }
        }

        return $next($request);
    }
}
