<?php

declare(strict_types=1);

namespace App\Http\Middleware\Admin;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * The super-admin panel only answers from ADMIN_IP_ALLOWLIST (comma-separated IPs or CIDRs).
 * Empty list: open in local, closed everywhere else (404, so the panel isn't advertised).
 */
final class RestrictAdminIp
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var list<string> $allowed */
        $allowed = config('ops.admin_ip_allowlist');

        $open = $allowed === [] ? app()->environment('local') : IpUtils::checkIp((string) $request->ip(), $allowed);
        abort_unless($open, 404);

        return $next($request);
    }
}
