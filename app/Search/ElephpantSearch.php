<?php

declare(strict_types=1);

namespace App\Search;

interface ElephpantSearch
{
    /** @var array<int, 'years'|'colors'|'sizes'> */
    public const array FILTERS = ['years', 'colors', 'sizes'];

    /**
     * Values of one filter are alternatives, different filters must all match.
     *
     * @param array<string, array<int, string>> $filters keyed by the names in FILTERS
     */
    public function search(string $query, array $filters = []): ElephpantSearchResult;

    /**
     * Completions of what the visitor is typing. `highlighted` is safe HTML: escaped, except for `<mark>`.
     *
     * @return array<int, array{value: string, highlighted: string}>
     */
    public function suggest(string $query): array;

    /**
     * Other queries worth trying, for a search that found nothing.
     *
     * @return array<int, string>
     */
    public function similarQueries(string $query): array;
}
