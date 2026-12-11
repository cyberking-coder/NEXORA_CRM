<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Http\RequestId;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Gives every request an id (or keeps a safe one from the load balancer) for logs and support. */
final class AssignRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = RequestId::sanitize($request->headers->get('X-Request-Id')) ?? (string) Str::ulid();
        RequestId::set($id);
        Log::shareContext(['request_id' => $id]);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $id);

        return $response;
    }

    public function terminate(): void
    {
        RequestId::reset();
    }
}
