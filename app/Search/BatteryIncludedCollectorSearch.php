<?php

declare(strict_types=1);

namespace App\Search;

use BatteryIncludedSdk\Client\ApiClient;
use BatteryIncludedSdk\Exception\BatteryIncludedException;
use BatteryIncludedSdk\Shop\BrowseResponse;
use BatteryIncludedSdk\Shop\BrowseSearchStruct;
use BatteryIncludedSdk\Shop\BrowseService;
use BatteryIncludedSdk\Shop\FacetSelectDto;
use Illuminate\Support\Facades\Log;

/**
 * Searches the collectors of the BatteryIncluded collection, the database answers whenever the service fails.
 */
final readonly class BatteryIncludedCollectorSearch implements CollectorSearch
{
    public function __construct(
        private ApiClient $apiClient,
        private DatabaseCollectorSearch $fallback,
    ) {
    }

    public function search(string $query, int $limit = 20): array
    {
        $query = trim($query);

        if ($query === '') {
            return [];
        }

        try {
            $searchStruct = new BrowseSearchStruct()
                ->setQuery($query)
                ->setLocale((string) config('batteryincluded.locale', 'en'))
                ->setPerPage($limit)
                ->addFilter('type', CollectorDocument::TYPE);

            $response = new BrowseService($this->apiClient)->browse($searchStruct);
        } catch (BatteryIncludedException $batteryIncludedException) {
            Log::warning('BatteryIncluded collector search failed, falling back to the database search.', [
                'error' => $batteryIncludedException->getMessage(),
            ]);

            return $this->fallback->search($query, $limit);
        }

        if (!$response->isSuccessful()) {
            Log::warning('BatteryIncluded collector search failed, falling back to the database search.', [
                'status' => $response->getStatusCode(),
                'error'  => $response->getErrorMessage(),
            ]);

            return $this->fallback->search($query, $limit);
        }

        return $this->hitIds($response);
    }

    public function findTraders(array $wantedElephpantIds, array $spareElephpantIds, int $limit = 20): array
    {
        if ($wantedElephpantIds === [] || $spareElephpantIds === []) {
            return [];
        }

        try {
            $searchStruct = new BrowseSearchStruct()
                ->setLocale((string) config('batteryincluded.locale', 'en'))
                ->setPerPage($limit)
                ->addFilter('type', CollectorDocument::TYPE)
                ->addFilters($this->tradeFilters($wantedElephpantIds, $spareElephpantIds));

            $response = new BrowseService($this->apiClient)->browse($searchStruct);
        } catch (BatteryIncludedException $batteryIncludedException) {
            Log::warning('BatteryIncluded trader search failed, falling back to the database search.', [
                'error' => $batteryIncludedException->getMessage(),
            ]);

            return $this->fallback->findTraders($wantedElephpantIds, $spareElephpantIds, $limit);
        }

        if (!$response->isSuccessful()) {
            Log::warning('BatteryIncluded trader search failed, falling back to the database search.', [
                'status' => $response->getStatusCode(),
                'error'  => $response->getErrorMessage(),
            ]);

            return $this->fallback->findTraders($wantedElephpantIds, $spareElephpantIds, $limit);
        }

        return $this->hitIds($response);
    }

    public function countGiversByElephpant(array $wantedElephpantIds, array $spareElephpantIds): array
    {
        if ($wantedElephpantIds === []) {
            return [];
        }

        $doublesField = CollectorDocument::FIELD_PREFIX.'doubles';
        $filters = $spareElephpantIds !== []
            ? [CollectorDocument::FIELD_PREFIX.'missing' => array_map(strval(...), array_values($spareElephpantIds))]
            : [CollectorDocument::FIELD_PREFIX.'collecting' => [CollectorDocument::COLLECTING]];

        try {
            $searchStruct = new BrowseSearchStruct()
                ->setLocale((string) config('batteryincluded.locale', 'en'))
                ->setPerPage(1)
                ->addFilter('type', CollectorDocument::TYPE)
                ->addFilters($filters);

            $response = new BrowseService($this->apiClient)->browse($searchStruct);
        } catch (BatteryIncludedException $batteryIncludedException) {
            Log::warning('BatteryIncluded doubles facet failed, falling back to the database.', [
                'error' => $batteryIncludedException->getMessage(),
            ]);

            return $this->fallback->countGiversByElephpant($wantedElephpantIds, $spareElephpantIds);
        }

        if ($response->isSuccessful() && $response->getFound() === 0) {
            return [];
        }

        foreach ($response->isSuccessful() ? $response->getFacets() : [] as $facet) {
            if ($facet->getFieldName() !== $doublesField || !$facet instanceof FacetSelectDto) {
                continue;
            }

            $wanted = array_flip($wantedElephpantIds);
            $givers = [];

            foreach ($facet->getValues() as $value) {
                $elephpantId = (string) $value->getName();

                if (ctype_digit($elephpantId) && isset($wanted[(int) $elephpantId]) && $value->getCount() > 0) {
                    $givers[(int) $elephpantId] = $value->getCount();
                }
            }

            return $givers;
        }

        Log::warning('BatteryIncluded delivered no doubles facet, falling back to the database.', [
            'status' => $response->getStatusCode(),
            'error'  => $response->getErrorMessage(),
        ]);

        return $this->fallback->countGiversByElephpant($wantedElephpantIds, $spareElephpantIds);
    }

    /**
     * @return array<int, int>
     */
    private function hitIds(BrowseResponse $response): array
    {
        $ids = [];

        foreach ($response->getRawHits() as $hit) {
            $documentId = is_array($hit) ? ($hit['document']['id'] ?? null) : null;

            if (!is_string($documentId) || !str_starts_with($documentId, CollectorDocument::ID_PREFIX)) {
                continue;
            }

            $id = substr($documentId, strlen(CollectorDocument::ID_PREFIX));

            if (ctype_digit($id)) {
                $ids[] = (int) $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Has a double of something wanted, and is missing something spare.
     *
     * @param array<int, int> $wantedElephpantIds
     * @param array<int, int> $spareElephpantIds
     *
     * @return array<string, array<int, string>>
     */
    private function tradeFilters(array $wantedElephpantIds, array $spareElephpantIds): array
    {
        return [
            CollectorDocument::FIELD_PREFIX.'doubles' => array_map(strval(...), array_values($wantedElephpantIds)),
            CollectorDocument::FIELD_PREFIX.'missing' => array_map(strval(...), array_values($spareElephpantIds)),
        ];
    }

    public function countByCountry(): array
    {
        return $this->countryFacet(
            [CollectorDocument::FIELD_PREFIX.'collecting' => [CollectorDocument::COLLECTING]]
        ) ?? $this->fallback->countByCountry();
    }

    public function countTradersByCountry(array $wantedElephpantIds, array $spareElephpantIds): array
    {
        if ($wantedElephpantIds === [] || $spareElephpantIds === []) {
            return [];
        }

        return $this->countryFacet($this->tradeFilters($wantedElephpantIds, $spareElephpantIds))
            ?? $this->fallback->countTradersByCountry($wantedElephpantIds, $spareElephpantIds);
    }

    /**
     * Collectors per country among the ones matching the filters, null when the service cannot tell.
     *
     * @param array<string, array<int, string>> $filters
     *
     * @return array<string, int>|null
     */
    private function countryFacet(array $filters): ?array
    {
        $countryField = CollectorDocument::FIELD_PREFIX.'country';

        try {
            $searchStruct = new BrowseSearchStruct()
                ->setLocale((string) config('batteryincluded.locale', 'en'))
                ->setPerPage(1)
                ->addFilter('type', CollectorDocument::TYPE)
                ->addFilters($filters);

            $response = new BrowseService($this->apiClient)->browse($searchStruct);
        } catch (BatteryIncludedException $batteryIncludedException) {
            Log::warning('BatteryIncluded country facet failed, falling back to the database.', [
                'error' => $batteryIncludedException->getMessage(),
            ]);

            return null;
        }

        if ($response->isSuccessful() && $response->getFound() === 0) {
            return [];
        }

        foreach ($response->isSuccessful() ? $response->getFacets() : [] as $facet) {
            if ($facet->getFieldName() !== $countryField || !$facet instanceof FacetSelectDto) {
                continue;
            }

            $counts = [];

            foreach ($facet->getValues() as $value) {
                if ($value->getName() !== '') {
                    $counts[(string) $value->getName()] = $value->getCount();
                }
            }

            return $counts;
        }

        Log::warning('BatteryIncluded delivered no country facet, falling back to the database.', [
            'status' => $response->getStatusCode(),
            'error'  => $response->getErrorMessage(),
        ]);

        return null;
    }
}
