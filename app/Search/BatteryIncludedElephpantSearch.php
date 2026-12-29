<?php

declare(strict_types=1);

namespace App\Search;

use BatteryIncludedSdk\Client\ApiClient;
use BatteryIncludedSdk\Exception\BatteryIncludedException;
use BatteryIncludedSdk\Service\Response;
use BatteryIncludedSdk\Shop\BrowseResponse;
use BatteryIncludedSdk\Shop\BrowseSearchStruct;
use BatteryIncludedSdk\Shop\BrowseService;
use BatteryIncludedSdk\Shop\FacetSelectDto;
use BatteryIncludedSdk\SimilarSearch\SimilarSearchService;
use BatteryIncludedSdk\Suggest\SuggestSearchStruct;
use BatteryIncludedSdk\Suggest\SuggestService;
use Illuminate\Support\Facades\Log;

/**
 * Searches the BatteryIncluded collection. A page must still render while the service is down, so every failure is
 * logged and answered by the database search instead.
 */
final readonly class BatteryIncludedElephpantSearch implements ElephpantSearch
{
    /** @var array<string, string> */
    public const array FILTER_FIELDS = [
        'years'  => ElephpantDocument::FIELD_PREFIX.'year',
        'colors' => ElephpantDocument::FIELD_PREFIX.'color',
        'sizes'  => ElephpantDocument::FIELD_PREFIX.'format',
    ];

    private const int PER_PAGE = 250;

    private const int MAX_PAGES = 10;

    private const int SUGGESTION_LIMIT = 5;

    public function __construct(
        private ApiClient $apiClient,
        private DatabaseElephpantSearch $fallback,
    ) {
    }

    public function search(string $query, array $filters = []): ElephpantSearchResult
    {
        try {
            $browseService = new BrowseService($this->apiClient);
            $ids = [];
            $facets = [];
            $page = 1;

            do {
                $response = $browseService->browse($this->browseStruct($query, $filters, $page));

                if (!$response->isSuccessful()) {
                    $this->logFailure('browse', $response);

                    return $this->fallback->search($query, $filters);
                }

                if ($page === 1) {
                    $facets = $this->facets($response);
                }

                array_push($ids, ...$this->hitIds($response));
                $page++;
            } while ($page <= min($response->getPages(), self::MAX_PAGES));

            return new ElephpantSearchResult(array_values(array_unique($ids)), $facets);
        } catch (BatteryIncludedException $batteryIncludedException) {
            $this->logException('browse', $batteryIncludedException);

            return $this->fallback->search($query, $filters);
        }
    }

    public function suggest(string $query): array
    {
        $query = trim($query);

        if ($query === '') {
            return [];
        }

        try {
            $searchStruct = new SuggestSearchStruct()
                ->setQuery($query)
                ->setLocale($this->locale())
                ->addFilter('type', ElephpantDocument::TYPE);

            $response = new SuggestService($this->apiClient)->suggestWithFilter($searchStruct);
        } catch (BatteryIncludedException $batteryIncludedException) {
            $this->logException('suggest', $batteryIncludedException);

            return $this->fallback->suggest($query);
        }

        if (!$response->isSuccessful()) {
            $this->logFailure('suggest', $response);

            return $this->fallback->suggest($query);
        }

        $suggestions = [];

        foreach ($response->getQueryCompletions() as $completion) {
            $value = trim($completion->getValue());

            if ($value === '' || mb_strtolower($value) === mb_strtolower($query) || isset($suggestions[$value])) {
                continue;
            }

            $suggestions[$value] = [
                'value'       => $value,
                'highlighted' => $this->escapeExceptMark($completion->getHighlighted() !== '' ? $completion->getHighlighted() : $value),
            ];
        }

        return array_slice(array_values($suggestions), 0, self::SUGGESTION_LIMIT);
    }

    public function similarQueries(string $query): array
    {
        $query = trim($query);

        if ($query === '') {
            return [];
        }

        try {
            $response = new SimilarSearchService($this->apiClient)->search($query, $this->locale());
        } catch (BatteryIncludedException $batteryIncludedException) {
            $this->logException('similar-search', $batteryIncludedException);

            return [];
        }

        if (!$response->isSuccessful()) {
            $this->logFailure('similar-search', $response);

            return [];
        }

        $queries = [];

        foreach ($response->getSimilarSearches() as $similarSearch) {
            $similarQuery = trim($similarSearch->getQuery());

            if ($similarQuery !== '' && mb_strtolower($similarQuery) !== mb_strtolower($query)) {
                $queries[$similarQuery] = $similarQuery;
            }
        }

        return array_slice(array_values($queries), 0, self::SUGGESTION_LIMIT);
    }

    /**
     * @param array<string, array<int, string>> $filters
     */
    private function browseStruct(string $query, array $filters, int $page): BrowseSearchStruct
    {
        $searchStruct = new BrowseSearchStruct()
            ->setQuery($query)
            ->setLocale($this->locale())
            ->setPerPage(self::PER_PAGE)
            ->setPage($page)
            ->addFilter('type', ElephpantDocument::TYPE);

        foreach (self::FILTER_FIELDS as $filter => $field) {
            foreach ($filters[$filter] ?? [] as $value) {
                $searchStruct->addFilter($field, (string) $value);
            }
        }

        return $searchStruct;
    }

    /**
     * @return array<int, int>
     */
    private function hitIds(BrowseResponse $response): array
    {
        $ids = [];

        foreach ($response->getRawHits() as $hit) {
            $documentId = is_array($hit) ? ($hit['document']['id'] ?? null) : null;

            if (!is_string($documentId) || !str_starts_with($documentId, ElephpantDocument::ID_PREFIX)) {
                continue;
            }

            $id = substr($documentId, strlen(ElephpantDocument::ID_PREFIX));

            if (ctype_digit($id)) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    /**
     * Only the filters configured in the portal come back as facets, the others stay without counts.
     *
     * @return array<string, array<string, int>>
     */
    private function facets(BrowseResponse $response): array
    {
        $filtersByField = array_flip(self::FILTER_FIELDS);
        $facets = [];

        foreach ($response->getFacets() as $facet) {
            $filter = $filtersByField[$facet->getFieldName()] ?? null;

            if ($filter === null || !$facet instanceof FacetSelectDto) {
                continue;
            }

            $facets[$filter] = [];

            foreach ($facet->getValues() as $value) {
                $facets[$filter][(string) $value->getName()] = $value->getCount();
            }
        }

        return $facets;
    }

    private function escapeExceptMark(string $html): string
    {
        return str_replace(['&lt;mark&gt;', '&lt;/mark&gt;'], ['<mark>', '</mark>'], e($html));
    }

    private function locale(): string
    {
        return (string) config('batteryincluded.locale', 'en');
    }

    private function logFailure(string $operation, Response $response): void
    {
        Log::warning('BatteryIncluded '.$operation.' failed, falling back to the database search.', [
            'status' => $response->getStatusCode(),
            'error'  => $response->getErrorMessage(),
        ]);
    }

    private function logException(string $operation, BatteryIncludedException $exception): void
    {
        Log::warning('BatteryIncluded '.$operation.' failed, falling back to the database search.', [
            'error' => $exception->getMessage(),
        ]);
    }
}
