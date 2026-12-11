<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\Roles;
use App\Support\Http\ProblemException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Owners and Admins must turn on two-factor authentication before using the app (D-031). */
final class EnsureTwoFactorEnrolled
{
    public function __construct(private readonly Roles $roles) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && ! $user->hasTwoFactor() && $this->roles->requiresTwoFactor($user->roleName())) {
            throw new ProblemException(403, 'auth.two_factor_required', 'Turn on two-factor authentication to continue.', 'Your role requires two-factor authentication. Set it up in Settings → Security.');
        }

        return $next($request);
    }
}
