<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Concerns;

use App\Modules\Tenancy\Exceptions\MissingTenantContext;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For every model with a tenant_id column (G1).
 *
 * - Reads are limited to the current tenant; with no tenant they throw (fail closed).
 * - New records get the current tenant; a record cannot be created for, or moved to,
 *   another tenant.
 *
 * @mixin Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            $tenancy = app(Tenancy::class);
            $current = $tenancy->id();
            $given = $model->getAttribute('tenant_id');

            if ($current === null) {
                if ($given === null || ! $tenancy->bypassed()) {
                    throw new MissingTenantContext('Creating '.$model->getTable().' without a tenant.');
                }

                return;
            }

            if ($given !== null && (int) $given !== $current && ! $tenancy->bypassed()) {
                throw new MissingTenantContext('Creating '.$model->getTable().' for a different tenant than the current one.');
            }

            $model->setAttribute('tenant_id', $given ?? $current);
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('tenant_id')) {
                throw new MissingTenantContext('Records cannot move between tenants ('.$model->getTable().').');
            }
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
