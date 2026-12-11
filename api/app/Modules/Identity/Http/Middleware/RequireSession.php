<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Models\PersonalAccessToken;
use App\Modules\Identity\Models\User;
use App\Support\Http\ProblemException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Account security actions (password, 2FA, sessions, tokens) need a signed-in browser, not an API token. */
final class RequireSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && $user->currentAccessToken() instanceof PersonalAccessToken) {
            throw new ProblemException(403, 'auth.session_required', 'This action isn’t available with an API token.', 'Sign in to NEXORA in a browser to do this.');
        }

        return $next($request);
    }
}
