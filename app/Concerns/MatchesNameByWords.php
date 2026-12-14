<?php

namespace App\Concerns;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Search a model by its name one word at a time, so "henri sousa" finds "Henrique Xavier Sousa".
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
        foreach (self::searchWords($search) as $word) {
            $query->whereLike('name', "%{$word}%");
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
            'case when lower(name) like ? then 0 when lower(name) like ? then 1 else 2 end',
            ["{$firstWord}%", "% {$firstWord}%"],
        )->orderBy('name');
    }

    /**
     * Split the search term into its lower-cased words.
     *
     * @return list<string>
     */
    private static function searchWords(string $search): array
    {
        return explode(' ', Str::lower(Str::squish($search)));
    }
}
