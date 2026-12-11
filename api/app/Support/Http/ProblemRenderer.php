<?php

declare(strict_types=1);

namespace App\Support\Http;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Renders every exception on API routes as problem+json with a stable code. Internal details
 * (messages of unexpected exceptions, stack traces) never reach the client outside debug mode.
 */
final class ProblemRenderer
{
    public static function register(Exceptions $exceptions): void
    {
        // Deliberate client errors (4xx problems) are answers, not incidents: keep them out of
        // the error log and Sentry.
        $exceptions->dontReportWhen(fn (Throwable $e) => $e instanceof ProblemException && $e->status < 500);

        $exceptions->shouldRenderJsonWhen(fn (Request $request) => self::isApi($request) || $request->expectsJson());

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! self::isApi($request) && ! $request->expectsJson()) {
                return null;
            }

            return self::render($e);
        });
    }

    public static function isApi(Request $request): bool
    {
        return $request->is('api/*') || $request->is('sanctum/*');
    }

    public static function render(Throwable $e): JsonResponse
    {
        if ($e instanceof ProblemException) {
            return Problem::response($e->status, $e->problemCode, $e->title, $e->getMessage() ?: null, $e->errors, $e->headers, $e->extensions);
        }

        if ($e instanceof ValidationException) {
            /** @var array<string, list<string>> $errors */
            $errors = $e->errors();

            return Problem::response(422, 'validation.failed', 'The data you sent is not valid.', $e->getMessage(), $errors);
        }

        if ($e instanceof AuthenticationException) {
            return Problem::response(401, 'auth.unauthenticated', 'You need to sign in.');
        }

        if ($e instanceof TokenMismatchException) {
            return Problem::response(419, 'auth.csrf_mismatch', 'Your session expired. Reload the page and try again.');
        }

        if ($e instanceof AuthorizationException || $e instanceof AccessDeniedHttpException) {
            return Problem::response(403, 'auth.forbidden', 'You don’t have permission to do this.');
        }

        if ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
            // Records in other tenants are reported exactly like records that don't exist.
            return Problem::response(404, 'resource.not_found', 'Not found.');
        }

        if ($e instanceof MethodNotAllowedHttpException) {
            return Problem::response(405, 'http.method_not_allowed', 'This method is not allowed here.', null, null, $e->getHeaders());
        }

        if ($e instanceof ThrottleRequestsException) {
            return Problem::response(429, 'rate_limited', 'Too many requests. Please wait and try again.', null, null, $e->getHeaders());
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $known = [
                401 => ['auth.unauthenticated', 'You need to sign in.'],
                403 => ['auth.forbidden', 'You don’t have permission to do this.'],
                404 => ['resource.not_found', 'Not found.'],
                503 => ['service.unavailable', 'The service is temporarily unavailable.'],
            ];
            if (isset($known[$status])) {
                return Problem::response($status, $known[$status][0], $known[$status][1], null, null, $e->getHeaders());
            }
            $title = $status >= 500 ? 'The service is temporarily unavailable.' : 'The request could not be completed.';

            return Problem::response($status, 'http.'.$status, $title, null, null, $e->getHeaders());
        }

        $detail = config('app.debug') ? $e::class.': '.$e->getMessage() : 'Something went wrong on our side. Quote the request id if you contact support.';

        return Problem::response(500, 'server.error', 'Unexpected error.', $detail);
    }
}
