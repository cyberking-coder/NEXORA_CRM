<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Read model over Laravel's failed_jobs table: the dead-letter list in the admin panel (G5).
 *
 * @property int $id
 * @property string $uuid
 * @property string $connection
 * @property string $queue
 * @property string $payload
 * @property string $exception
 * @property CarbonImmutable $failed_at
 */
final class FailedJob extends Model
{
    public $timestamps = false;

    protected $table = 'failed_jobs';

    protected function casts(): array
    {
        return ['failed_at' => 'immutable_datetime'];
    }

    public function jobName(): string
    {
        $payload = json_decode($this->payload, true);

        return is_array($payload) && is_string($payload['displayName'] ?? null) ? $payload['displayName'] : 'Unknown job';
    }

    public function tenantId(): ?int
    {
        $payload = json_decode($this->payload, true);

        return is_array($payload) && is_int($payload['tenant_id'] ?? null) ? $payload['tenant_id'] : null;
    }

    public function summary(): string
    {
        return strtok($this->exception, "\n") ?: '';
    }
}
