<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 */
final class Tag extends Model
{
    use BelongsToTenant;

    protected $fillable = ['name'];

    /**
     * Ids of the named tags, creating missing ones.
     *
     * @param  list<string>  $names
     * @return list<int>
     */
    public static function idsFor(array $names): array
    {
        $clean = array_values(array_unique(array_filter(array_map(static fn (string $n) => mb_substr(trim($n), 0, 40), $names), static fn (string $n) => $n !== '')));
        $ids = [];
        foreach ($clean as $name) {
            $ids[] = (int) self::query()->firstOrCreate(['name' => $name])->getKey();
        }

        return $ids;
    }
}
