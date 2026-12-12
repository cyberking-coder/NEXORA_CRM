<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Page-number lists for tables (D-023): ?page=1&per_page=25|50|100&sort=-created_at.
 * The total is counted up to 10,001 rows so large tenants stay fast; above that the UI shows
 * "10,000+".
 */
final class Listing
{
    public const PAGE_SIZES = [10, 25, 50, 100];

    public const COUNT_CAP = 10_000;

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, string|Expression>  $sorts  public sort key → column or expression
     * @return array{0: Collection<int, TModel>, 1: array{page: int, per_page: int, total: int, total_capped: bool, last_page: int, sort: string}}
     */
    public static function paginate(Builder $query, Request $request, array $sorts, string $defaultSort = '-created_at'): array
    {
        $perPage = (int) $request->integer('per_page', 25);
        if (! in_array($perPage, self::PAGE_SIZES, true)) {
            $perPage = 25;
        }
        $page = max(1, (int) $request->integer('page', 1));

        $sort = (string) $request->query('sort', $defaultSort);
        $key = ltrim($sort, '-');
        if (! isset($sorts[$key])) {
            $sort = $defaultSort;
            $key = ltrim($sort, '-');
        }
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $table = $query->getModel()->getTable();

        $countQuery = $query->clone()->toBase();
        $countQuery->orders = null;
        $total = (int) DB::connection($query->getModel()->getConnectionName())->query()
            ->fromSub($countQuery->select("{$table}.id")->limit(self::COUNT_CAP + 1), 'capped')
            ->count();
        $capped = $total > self::COUNT_CAP;

        $items = $query
            ->orderBy($sorts[$key], $direction)
            ->orderBy("{$table}.id", $direction)
            ->forPage($page, $perPage)
            ->get();

        return [$items, [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $capped ? self::COUNT_CAP : $total,
            'total_capped' => $capped,
            'last_page' => max(1, (int) ceil(($capped ? self::COUNT_CAP : $total) / $perPage)),
            'sort' => $sort,
        ]];
    }

    /**
     * Comma-separated or repeated filter values: filter[status]=New,Contacted.
     *
     * @return list<string>
     */
    public static function filterValues(Request $request, string $name): array
    {
        $raw = $request->input("filter.{$name}");
        if ($raw === null || $raw === '') {
            return [];
        }
        $values = is_array($raw) ? $raw : explode(',', (string) $raw);

        return array_values(array_filter(array_map(static fn ($v) => trim((string) $v), $values), static fn (string $v) => $v !== ''));
    }
}
