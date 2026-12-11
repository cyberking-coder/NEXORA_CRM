<?php

declare(strict_types=1);

namespace App\Support\Http;

use Illuminate\Http\JsonResponse;

/**
 * RFC 9457 problem details. Every API error response uses this shape:
 *
 *     { "type", "title", "status", "detail", "code", "request_id", "errors"? }
 *
 * `code` is stable and machine-readable (for example `validation.failed`,
 * `integration.awaiting_configuration`); clients branch on it, never on `title` or `detail`.
 */
final class Problem
{
    public const TYPE_BASE = 'https://docs.nexora.in/problems/';

    /**
     * @param  array<string, list<string>>|null  $errors  field errors for 422 responses
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $extensions  extra members (RFC 9457 §3.2), e.g. "duplicates"
     */
    public static function response(
        int $status,
        string $code,
        string $title,
        ?string $detail = null,
        ?array $errors = null,
        array $headers = [],
        array $extensions = [],
    ): JsonResponse {
        $body = [
            'type' => self::TYPE_BASE.str_replace('.', '/', $code),
            'title' => $title,
            'status' => $status,
            'detail' => $detail ?? $title,
            'code' => $code,
            'request_id' => RequestId::current(),
        ];
        if ($errors !== null) {
            $body['errors'] = $errors;
        }
        $body += $extensions;

        return new JsonResponse($body, $status, ['Content-Type' => 'application/problem+json'] + $headers);
    }
}
