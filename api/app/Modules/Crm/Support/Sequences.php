<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Support\Facades\DB;

/** Gap-free per-tenant counters (ticket numbers), taken under a row lock. */
final class Sequences
{
    public static function next(string $name): int
    {
        $tenantId = app(Tenancy::class)->require()->id;

        return DB::transaction(function () use ($tenantId, $name): int {
            DB::table('record_sequences')->insertOrIgnore(['tenant_id' => $tenantId, 'name' => $name, 'next_value' => 1]);
            $value = (int) DB::table('record_sequences')->where('tenant_id', $tenantId)->where('name', $name)->lockForUpdate()->value('next_value');
            DB::table('record_sequences')->where('tenant_id', $tenantId)->where('name', $name)->update(['next_value' => $value + 1]);

            return $value;
        });
    }
}
