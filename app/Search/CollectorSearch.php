<?php

declare(strict_types=1);

namespace App\Search;

interface CollectorSearch
{
    /**
     * Ids of the collectors with a public herd whose name or username matches, best match first.
     *
     * @return array<int, int>
     */
    public function search(string $query, int $limit = 20): array;

    /**
     * Number of collectors per country code. Counts the people the ranking lists: a public herd holding at least
     * one elePHPant, so a mere registration does not count.
     *
     * @return array<string, int>
     */
    public function countByCountry(): array;

    /**
     * Number of collectors with a public herd one can trade with, per country code: they have a double of one of
     * the wanted elePHPants and are missing one of the spare ones.
     *
     * @param array<int, int> $wantedElephpantIds elePHPants the asking collector does not own
     * @param array<int, int> $spareElephpantIds  elePHPants the asking collector has a double of
     *
     * @return array<string, int>
     */
    public function countTradersByCountry(array $wantedElephpantIds, array $spareElephpantIds): array;

    /**
     * Ids of collectors with a public herd one can trade with, see countTradersByCountry() for the two lists.
     *
     * @param array<int, int> $wantedElephpantIds
     * @param array<int, int> $spareElephpantIds
     *
     * @return array<int, int>
     */
    public function findTraders(array $wantedElephpantIds, array $spareElephpantIds, int $limit = 20): array;

    /**
     * For each wanted elePHPant the number of collectors with a public herd who have a double of it. With spare
     * elePHPants only the collectors missing one of them count, so the ones a trade is possible with; without,
     * everybody holding a double counts. ElePHPants nobody has a double of are left out.
     *
     * @param array<int, int> $wantedElephpantIds
     * @param array<int, int> $spareElephpantIds
     *
     * @return array<int, int> keyed by elePHPant id
     */
    public function countGiversByElephpant(array $wantedElephpantIds, array $spareElephpantIds): array;
}
