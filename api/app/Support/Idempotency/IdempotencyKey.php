<?php

declare(strict_types=1);

namespace App\Support\Idempotency;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * A stored response for an Idempotency-Key, kept for 24 hours.
 *
 * @property int $id
 * @property string $scope_hash
 * @property int|null $tenant_id
 * @property string $request_hash
 * @property int $status
 * @property array<string, string> $headers
 * @property string $body
 * @property CarbonImmutable $expires_at
 */
final class IdempotencyKey extends Model
{
    use MassPrunable;

    protected $fillable = ['scope_hash', 'tenant_id', 'request_hash', 'status', 'headers', 'body', 'expires_at'];

    protected function casts(): array
    {
        return ['headers' => 'array', 'expires_at' => 'immutable_datetime', 'status' => 'integer'];
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->where('expires_at', '<', now());
    }
}
