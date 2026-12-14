<?php

namespace App\Concerns;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Search a model by its name one word at a time, so "henri sousa" finds "Henrique Xavier Sousa".
 *
 * The words reach LIKE as typed, with its wildcards escaped: SQLite only ignores the case of ASCII letters, so
 * lower-casing them would stop "Érica" from finding "Érica".
 */
trait MatchesNameByWords
{
    /**
     * Scope the query to records whose name contains every word of the search term, in any order.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function matchingName(Builder $query, string $search): void
    {
        $sql = self::isPostgres($query) ? "name ilike ? escape '!'" : "name like ? escape '!'";

        foreach (self::searchWords($search) as $word) {
            $query->whereRaw($sql, ["%{$word}%"]);
        }
    }

    /**
     * Order the query by how well the name matches the search term: names starting with its first word come
     * first, then names with a word starting with it, then the rest, each group by name.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function orderByNameMatch(Builder $query, string $search): void
    {
        $firstWord = self::searchWords($search)[0];

        $query->orderByRaw(
            self::isPostgres($query)
                ? "case when name ilike ? escape '!' then 0 when name ilike ? escape '!' then 1 else 2 end"
                : "case when name like ? escape '!' then 0 when name like ? escape '!' then 1 else 2 end",
            ["{$firstWord}%", "% {$firstWord}%"],
        )->orderBy('name');
    }

    /**
     * Split the search term into its words, with the LIKE wildcards escaped by "!".
     *
     * @return list<string>
     */
    private static function searchWords(string $search): array
    {
        return explode(' ', str_replace(['!', '%', '_'], ['!!', '!%', '!_'], Str::squish($search)));
    }

    /**
     * Whether the query runs on Postgres, the one database whose LIKE minds case and so needs ILIKE.
     *
     * @param  Builder<self>  $query
     */
    private static function isPostgres(Builder $query): bool
    {
        return $query->getModel()->getConnection()->getDriverName() === 'pgsql';
    }
}
