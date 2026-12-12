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
        [$page, $perPage] = self::pageOf($request);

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

    /**
     * Pages a list sorted by a name that lives in another table (owner, company) without
     * sorting every row (D-104): counts rows per group from an index, walks the groups in name
     * order to find the ones the page covers, and reads only those rows. Rows with no group or
     * an unknown one come first in ascending order, like NULL in SQL; within a group, by id.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<int>  $order  group ids in ascending name order
     * @return array{0: Collection<int, TModel>, 1: array{page: int, per_page: int, total: int, total_capped: bool, last_page: int, sort: string}}
     */
    public static function paginateByGroups(Builder $query, Request $request, string $column, array $order, string $sort): array
    {
        [$page, $perPage] = self::pageOf($request);
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $qualified = $query->getModel()->getTable().'.'.$column;

        $base = $query->clone()->toBase();
        $base->orders = null;
        /** @var array<int|string, int> $counts group id ('' = none; PHP keeps numeric ids as int keys) → rows */
        $counts = [];
        foreach ($base->select(DB::raw("{$qualified} as grp"))->selectRaw('count(*) as n')->groupBy($qualified)->get() as $row) {
            $counts[(string) $row->grp] = (int) $row->n;
        }

        // Ascending: no group, groups nobody can name, then by name.
        $named = array_values(array_filter(array_map('strval', $order), fn (string $id) => isset($counts[$id])));
        $unnamed = array_values(array_diff(array_map('strval', array_keys($counts)), $named));
        usort($unnamed, fn (string $a, string $b) => $a === '' ? -1 : ($b === '' ? 1 : (int) $a <=> (int) $b));
        $groups = array_merge($unnamed, $named);
        if ($direction === 'desc') {
            $groups = array_reverse($groups);
        }

        $total = array_sum($counts);
        $from = ($page - 1) * $perPage;
        $to = $from + $perPage;
        $position = 0;
        $parts = [];
        foreach ($groups as $group) {
            $n = $counts[$group];
            if ($position >= $to) {
                break;
            }
            if ($position + $n > $from) {
                $skip = max(0, $from - $position);
                $parts[] = [$group, $skip, min($n - $skip, $to - $position - $skip)];
            }
            $position += $n;
        }

        // Groups the page holds whole are read in one query; partly covered ones (at most the
        // first and the last) and the no-group rows each in their own.
        $whole = array_values(array_filter(array_map(fn (array $p) => $p[1] === 0 && $p[2] === $counts[$p[0]] && $p[0] !== '' ? $p[0] : null, $parts)));
        $rows = [];
        if ($whole !== []) {
            foreach ($query->clone()->whereIn($qualified, array_map('intval', $whole))->orderBy("{$query->getModel()->getTable()}.id", $direction)->get() as $model) {
                $rows[(string) $model->getAttribute($column)][] = $model;
            }
        }
        $items = [];
        foreach ($parts as [$group, $skip, $take]) {
            if (! in_array($group, $whole, true)) {
                $part = $query->clone()
                    ->when($group === '', fn (Builder $q) => $q->whereNull($qualified), fn (Builder $q) => $q->where($qualified, (int) $group))
                    ->orderBy("{$query->getModel()->getTable()}.id", $direction)->offset($skip)->limit($take)->get();
                $rows[$group] = $part->all();
            }
            array_push($items, ...($rows[$group] ?? []));
        }

        $capped = $total > self::COUNT_CAP;

        return [new Collection($items), [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $capped ? self::COUNT_CAP : $total,
            'total_capped' => $capped,
            'last_page' => max(1, (int) ceil(($capped ? self::COUNT_CAP : $total) / $perPage)),
            'sort' => $sort,
        ]];
    }

    /** @return array{0: int, 1: int} page, rows per page */
    private static function pageOf(Request $request): array
    {
        $perPage = (int) $request->integer('per_page', 25);
        if (! in_array($perPage, self::PAGE_SIZES, true)) {
            $perPage = 25;
        }

        return [max(1, (int) $request->integer('page', 1)), $perPage];
    }
}
