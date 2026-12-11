<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models\Concerns;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Tenant-owned record with a public ULID, addressed by it in URLs.
 *
 * @mixin Model
 */
trait CrmRecord
{
    use BelongsToTenant, HasUlids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }
}
