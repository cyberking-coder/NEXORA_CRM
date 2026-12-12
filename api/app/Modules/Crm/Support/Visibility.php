<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

use App\Modules\Identity\Contracts\Viewer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Record visibility by role (D-038): own → records the viewer owns, team → records owned by the
 * viewer's team, all → everything in the tenant. Records outside it are 404 (spec §4).
 */
final class Visibility
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns  owner-like columns; any match makes the record visible
     * @return Builder<TModel>
     */
    public static function apply(Builder $query, Viewer $viewer, array $columns = ['owner_id']): Builder
    {
        if ($viewer->visibility() === 'all') {
            return $query;
        }
        $ids = $viewer->visibleOwnerIds();
        $table = $query->getModel()->getTable();

        return $query->where(function (Builder $q) use ($columns, $ids, $table): void {
            foreach ($columns as $column) {
                $q->orWhereIn("{$table}.{$column}", $ids);
            }
        });
    }

    /** @param list<int|null> $owners */
    public static function allows(Viewer $viewer, array $owners): bool
    {
        if ($viewer->visibility() === 'all') {
            return true;
        }

        return array_intersect(array_filter($owners, static fn ($o) => $o !== null), $viewer->visibleOwnerIds()) !== [];
    }
}
