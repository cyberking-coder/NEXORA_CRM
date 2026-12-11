<?php

declare(strict_types=1);

namespace App\Support\Idempotency;

use App\Modules\Tenancy\Support\Tenancy;
use App\Support\Http\ProblemException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Safe retries for writes (D-040). When a POST/PUT/PATCH/DELETE carries `Idempotency-Key`,
 * the first response (other than a 5xx) is stored for 24 hours and replayed for the same key
 * with `Idempotent-Replayed: true`. The key is scoped to the tenant and the caller.
 *
 * - same key, different request body → 422 idempotency.key_reused
 * - same key while the first request is still running → 409 idempotency.in_progress
 */
final class EnsureIdempotency
{
    public const HEADER = 'Idempotency-Key';

    private const TTL_HOURS = 24;

    public function __construct(private readonly Tenancy $tenancy) {}

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->headers->get(self::HEADER);
        if ($key === null || ! in_array($request->getMethod(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $next($request);
        }

        if (strlen($key) < 8 || strlen($key) > 128 || preg_match('/^[A-Za-z0-9_\-:.]+$/', $key) !== 1) {
            throw new ProblemException(422, 'idempotency.key_invalid', 'The Idempotency-Key header is not valid.', 'Use 8–128 letters, digits, dashes or underscores, for example a UUID.');
        }

        $caller = $request->user()?->getAuthIdentifier() ?? $request->ip();
        $scope = hash('sha256', implode('|', [$this->tenancy->id() ?? 0, $caller, $key]));
        $fingerprint = hash('sha256', implode('|', [$request->getMethod(), $request->path(), $request->getContent()]));

        $stored = IdempotencyKey::query()->where('scope_hash', $scope)->where('expires_at', '>', now())->first();
        if ($stored !== null) {
            return $this->replay($stored, $fingerprint);
        }

        $lock = Cache::lock('idempotency:'.$scope, 60);
        if (! $lock->get()) {
            throw new ProblemException(409, 'idempotency.in_progress', 'This request is still being processed.', 'Wait a moment and retry with the same Idempotency-Key.');
        }

        try {
            $stored = IdempotencyKey::query()->where('scope_hash', $scope)->where('expires_at', '>', now())->first();
            if ($stored !== null) {
                return $this->replay($stored, $fingerprint);
            }

            $response = $next($request);

            if ($response->getStatusCode() < 500) {
                IdempotencyKey::query()->where('scope_hash', $scope)->delete();
                IdempotencyKey::query()->create([
                    'scope_hash' => $scope,
                    'tenant_id' => $this->tenancy->id(),
                    'request_hash' => $fingerprint,
                    'status' => $response->getStatusCode(),
                    'headers' => array_filter([
                        'Content-Type' => $response->headers->get('Content-Type'),
                        'Location' => $response->headers->get('Location'),
                    ]),
                    'body' => (string) $response->getContent(),
                    'expires_at' => now()->addHours(self::TTL_HOURS),
                ]);
            }

            return $response;
        } finally {
            $lock->release();
        }
    }

    private function replay(IdempotencyKey $stored, string $fingerprint): Response
    {
        if (! hash_equals($stored->request_hash, $fingerprint)) {
            throw new ProblemException(422, 'idempotency.key_reused', 'This Idempotency-Key was already used for a different request.', 'Use a new key for a new request.');
        }

        return new Response($stored->body, $stored->status, $stored->headers + ['Idempotent-Replayed' => 'true']);
    }
}
