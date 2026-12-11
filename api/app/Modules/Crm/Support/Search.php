<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Typed search over a table (D-009): names through the FULLTEXT ngram index (any 2+ character
 * piece of a word matches, so "Shar" finds "Sharma"), emails by prefix, phones by digits.
 * Terms under 2 characters match nothing rather than scanning the table.
 */
final class Search
{
    public const MIN_LENGTH = 2;

    /** Matches considered for one search: one past the list's count cap, so it can say "10,000+". */
    public const MAX_MATCHES = Listing::COUNT_CAP + 1;

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $fulltext  columns covered by one FULLTEXT index, in index order
     * @param  list<string>  $prefix  columns matched with "term%"
     * @return Builder<TModel>
     */
    public static function apply(Builder $query, ?string $term, array $fulltext, array $prefix = ['email'], bool $phone = true): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }
        if (mb_strlen($term) < self::MIN_LENGTH) {
            return $query->whereRaw('1 = 0');
        }

        $model = $query->getModel();
        $table = $model->getTable();
        $boolean = self::booleanQuery($term);
        $digits = preg_replace('/\D+/', '', $term) ?? '';
        $like = addcslashes(mb_strtolower($term), '%_\\').'%';

        // Each way of matching is its own query on its own index, joined with UNION, and the
        // matching ids are found once. One WHERE with MATCH … OR … LIKE can't use the FULLTEXT
        // index and was re-run for the page and again for the total (load check: 415 → 155 ms
        // at 100k contacts). The parts start from the model's query, so the tenant scope applies.
        $parts = [];
        if ($boolean !== '' && $fulltext !== []) {
            $columns = implode(', ', array_map(static fn (string $c) => "`{$table}`.`{$c}`", $fulltext));
            $parts[] = $model->newQuery()->select("{$table}.id")->whereRaw("MATCH ({$columns}) AGAINST (? IN BOOLEAN MODE)", [$boolean])->toBase();
        }
        foreach ($prefix as $column) {
            $parts[] = $model->newQuery()->select("{$table}.id")->where("{$table}.{$column}", 'like', $like)->toBase();
        }
        if ($phone && strlen($digits) >= 4) {
            $parts[] = $model->newQuery()->select("{$table}.id")->where("{$table}.phone", 'like', '%'.$digits.'%')->toBase();
        }
        if ($parts === []) {
            return $query->whereRaw('1 = 0');
        }
        $union = array_shift($parts);
        foreach ($parts as $part) {
            $union->union($part);
        }
        $ids = $model->getConnection()->query()->fromSub($union, 'matches')->limit(self::MAX_MATCHES)->pluck('id')
            ->map(static fn ($id): int => (int) $id)->all();

        return $ids === [] ? $query->whereRaw('1 = 0') : $query->whereIntegerInRaw("{$table}.id", $ids);
    }

    /** Every word must be present: +"word" for each, quoted so ngram splits it consistently. */
    public static function booleanQuery(string $term): string
    {
        $words = preg_split('/[\s\-+<>()~*"@.,;:]+/u', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_filter($words, static fn (string $w) => mb_strlen($w) >= self::MIN_LENGTH);

        return implode(' ', array_map(static fn (string $w) => '+"'.$w.'"', $words));
    }
}
