<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Concerns;

use App\Modules\Tenancy\Exceptions\MissingTenantContext;
use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** Limits every query on a tenant-owned model to the current tenant, and fails closed. */
final class TenantScope implements Scope
{
    /**
     * @param  Builder<Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $tenancy = app(Tenancy::class);
        if ($tenancy->bypassed()) {
            return;
        }

        $id = $tenancy->id();
        if ($id === null) {
            throw new MissingTenantContext('Query on '.$model->getTable().' without a tenant. Set one with Tenancy::run() or use withoutTenancy() deliberately.');
        }

        $builder->where($model->qualifyColumn('tenant_id'), $id);
    }
}
