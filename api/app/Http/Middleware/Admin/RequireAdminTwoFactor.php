<?php

declare(strict_types=1);

namespace App\Http\Middleware\Admin;

use App\Models\Admin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Staff must enter their authenticator code after the password, every session (D-014). */
final class RequireAdminTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        if (auth('admin')->check() && Admin::current() === null) {
            return redirect()->route('admin.two-factor');
        }

        return $next($request);
    }
}
