<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Models\Concerns\CrmRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * A person's saved list view: filters, sort and columns.
 *
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property int $user_id
 * @property string $entity
 * @property string $name
 * @property array<string, mixed> $query
 * @property bool $shared
 */
final class SavedView extends Model
{
    use CrmRecord;

    protected $fillable = ['user_id', 'entity', 'name', 'query', 'shared'];

    protected function casts(): array
    {
        return ['query' => 'array', 'shared' => 'boolean'];
    }
}
