<?php

declare(strict_types=1);

namespace App\Support\Http;

use RuntimeException;

/**
 * Throw from application code to return a specific problem, for example
 * `throw new ProblemException(409, 'record.stale', 'This record changed.', 'Reload and try again.')`.
 */
class ProblemException extends RuntimeException
{
    /**
     * @param  array<string, list<string>>|null  $errors
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $extensions  extra members of the problem body
     */
    public function __construct(
        public readonly int $status,
        public readonly string $problemCode,
        public readonly string $title,
        ?string $detail = null,
        public readonly ?array $errors = null,
        public readonly array $headers = [],
        public readonly array $extensions = [],
    ) {
        parent::__construct($detail ?? '');
    }
}
