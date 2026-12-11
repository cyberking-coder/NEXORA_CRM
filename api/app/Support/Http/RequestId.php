<?php

declare(strict_types=1);

namespace App\Support\Http;

use Illuminate\Support\Str;

/** The id of the request being handled, echoed in X-Request-Id, logs and problem responses. */
final class RequestId
{
    private static ?string $current = null;

    public static function set(string $id): void
    {
        self::$current = $id;
    }

    public static function current(): string
    {
        return self::$current ??= (string) Str::ulid();
    }

    public static function reset(): void
    {
        self::$current = null;
    }

    /** Accepts a caller-supplied id only if it is short and safe to log. */
    public static function sanitize(?string $candidate): ?string
    {
        if ($candidate === null || preg_match('/^[A-Za-z0-9._-]{8,64}$/', $candidate) !== 1) {
            return null;
        }

        return $candidate;
    }
}
