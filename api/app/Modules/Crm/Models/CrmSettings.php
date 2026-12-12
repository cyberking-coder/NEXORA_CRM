<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use App\Support\Database\HasLockVersion;
use Illuminate\Database\Eloquent\Model;

/**
 * Per-tenant CRM settings: duplicate policy, scoring bands and decay, assignment defaults.
 *
 * @property int $id
 * @property int $tenant_id
 * @property array<string, mixed> $settings
 * @property int $lock_version
 */
final class CrmSettings extends Model
{
    use BelongsToTenant, HasLockVersion;

    public const DEFAULTS = [
        'duplicates' => ['on_exact' => 'block'],
        'scoring' => ['hot' => 70, 'warm' => 40, 'decay_points' => 5, 'decay_days' => 7],
        'assignment' => ['fallback' => 'creator'],
    ];

    protected $table = 'crm_settings';

    protected $fillable = ['settings'];

    /** Current tenant's settings, merged over the defaults. */
    public static function current(): self
    {
        /** @var self $row */
        $row = self::query()->firstOrCreate([], ['settings' => self::DEFAULTS]);

        return $row;
    }

    public function get(string $key): mixed
    {
        return data_get(array_replace_recursive(self::DEFAULTS, $this->settings), $key);
    }

    protected function casts(): array
    {
        return ['settings' => 'array', 'lock_version' => 'integer'];
    }
}
