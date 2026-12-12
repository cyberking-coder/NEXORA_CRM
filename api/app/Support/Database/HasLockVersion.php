<?php

declare(strict_types=1);

namespace App\Support\Database;

use App\Support\Http\ProblemException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Optimistic locking (G-2 / D-040): clients send the lock_version they read; an update made
 * against an older version is refused with 409 `record.stale` instead of overwriting someone
 * else's change.
 *
 * @mixin Model
 */
trait HasLockVersion
{
    /** New records start at version 1 in memory too, so a create response carries it. */
    public static function bootHasLockVersion(): void
    {
        static::creating(static function (Model $model): void {
            if ($model->getAttribute('lock_version') === null) {
                $model->setAttribute('lock_version', 1);
            }
        });
    }

    /**
     * Applies the attributes if the stored version still matches, and bumps the version.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function updateLocked(int $expectedVersion, array $attributes): static
    {
        DB::transaction(function () use ($expectedVersion, $attributes): void {
            $stored = static::query()->whereKey($this->getKey())->lockForUpdate()->value('lock_version');

            if ((int) $stored !== $expectedVersion) {
                throw new ProblemException(409, 'record.stale', 'Someone else changed this record.', 'Reload to see the latest version, then make your change again.');
            }

            $this->fill($attributes);
            if ($this->isDirty()) {
                $this->setAttribute('lock_version', $expectedVersion + 1);
                $this->save();
            }
        });

        return $this;
    }
}
