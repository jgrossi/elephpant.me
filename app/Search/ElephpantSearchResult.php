<?php

declare(strict_types=1);

namespace App\Search;

final readonly class ElephpantSearchResult
{
    /**
     * @param array<int, int>                $ids    matching elePHPant ids, best match first
     * @param array<string, array<string, int>> $facets number of matches per filter option, keyed by filter name;
     *                                                  a filter the backend delivers no counts for is missing
     */
    public function __construct(
        public array $ids,
        public array $facets = [],
    ) {
    }
}
