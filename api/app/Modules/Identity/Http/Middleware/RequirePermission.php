<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Models\User;
use App\Support\Http\ProblemException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route guard: `->middleware('allowed:contacts.view')`. Several permissions separated by `|`
 * mean any of them. Uses the effective permission (role in this tenant ∩ token abilities).
 */
final class RequirePermission
{
    public function handle(Request $request, Closure $next, string $permissions): Response
    {
        $user = $request->user();
        foreach (explode('|', $permissions) as $permission) {
            if ($user instanceof User && $user->allows($permission)) {
                return $next($request);
            }
        }

        throw new ProblemException(403, 'auth.forbidden', 'You don’t have permission to do this.', 'Your role in this business doesn’t include “'.str_replace('|', '” or “', $permissions).'”.');
    }
}
