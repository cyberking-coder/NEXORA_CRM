<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A subscription plan. Limits are nullable integers; null means unlimited.
 *
 * @property int $id
 * @property string $ulid
 * @property string $code
 * @property string $name
 * @property array<string, int|null> $limits
 * @property string $price_monthly
 * @property int $trial_days
 * @property bool $is_public
 */
final class Plan extends Model
{
    use HasUlids;

    public const TRIAL = 'trial';

    protected $fillable = ['code', 'name', 'limits', 'price_monthly', 'trial_days', 'is_public'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    protected function casts(): array
    {
        return [
            'limits' => 'array',
            'price_monthly' => 'decimal:2',
            'trial_days' => 'integer',
            'is_public' => 'boolean',
        ];
    }

    public function limit(string $key): ?int
    {
        $value = $this->limits[$key] ?? null;

        return $value === null ? null : (int) $value;
    }

    /** @return HasMany<Tenant, $this> */
    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class);
    }
}
