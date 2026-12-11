<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Support\Database\HasLockVersion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A business account. Every tenant-owned record carries its id (G1).
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string|null $legal_name
 * @property string|null $gstin
 * @property string|null $state_code
 * @property array<string, string|null>|null $billing_address
 * @property int $plan_id
 * @property string $status
 * @property CarbonImmutable|null $trial_ends_at
 * @property string|null $suspended_reason
 * @property string $timezone
 * @property int $fy_start_month
 * @property string $currency
 * @property array<string, mixed>|null $settings
 * @property int $lock_version
 * @property CarbonImmutable $created_at
 * @property-read Plan $plan
 */
final class Tenant extends Model
{
    use HasLockVersion, HasUlids, SoftDeletes;

    public const STATUS_TRIAL = 'trial';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'name', 'legal_name', 'gstin', 'state_code', 'billing_address', 'plan_id', 'status',
        'trial_ends_at', 'suspended_reason', 'timezone', 'fy_start_month', 'currency', 'settings',
    ];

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
            'billing_address' => 'array',
            'settings' => 'array',
            'trial_ends_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'fy_start_month' => 'integer',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return HasMany<Team, $this> */
    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    public function isUsable(): bool
    {
        return in_array($this->status, [self::STATUS_TRIAL, self::STATUS_ACTIVE], true);
    }
}
