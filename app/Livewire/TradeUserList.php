<?php

namespace App\Livewire;

use App\Queries\TradingUsersQuery;
use App\Queries\TradingUsersQueryOption;
use App\Search\CollectorSearch;
use App\Search\ElephpantSearch;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * @property-read array<int, int> $matchingElephpantIds
 * @property-read array<int, int> $matchingCollectorIds
 * @property-read array<string, array{name?: string, flag?: string, traders?: int}> $countryOptions
 */
class TradeUserList extends Component
{
    use WithPagination;

    private const int MIN_QUERY_LENGTH = 2;

    private const int COLLECTOR_LIMIT = 100;

    public ?string $country = null;

    public string $q = '';

    /** @var array<string, array{name?: string, flag?: string, traders?: int}> */
    public array $countries = [];

    protected $queryString = ['country' => ['except' => ''], 'q' => ['except' => '']];

    public function mount(?string $country = null, array $countries = []): void
    {
        $this->country = $country ?? request('country');
        $this->countries = $countries;
    }

    public function updatedCountry(): void
    {
        $this->resetPage();
    }

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    public function clearSearch(): void
    {
        $this->q = '';
        $this->resetPage();
    }

    public function isSearching(): bool
    {
        return mb_strlen(trim($this->q)) >= self::MIN_QUERY_LENGTH;
    }

    /**
     * ElePHPants matching the search box, so traders can be found by what they have to give.
     * Memoized per request because it may be answered by a remote search service.
     *
     * @return array<int, int>
     */
    #[Computed]
    public function matchingElephpantIds(): array
    {
        if (!$this->isSearching()) {
            return [];
        }

        return app(ElephpantSearch::class)->search(trim($this->q))->ids;
    }

    /**
     * Collectors the search service matches by name, memoized like the elePHPants above.
     *
     * @return array<int, int>
     */
    #[Computed]
    public function matchingCollectorIds(): array
    {
        if (!$this->isSearching()) {
            return [];
        }

        return app(CollectorSearch::class)->search(trim($this->q), self::COLLECTOR_LIMIT);
    }

    /**
     * Countries of the filter. While searching, the number of each country counts only the traders the search
     * keeps, so it matches the list the country leads to.
     *
     * @return array<string, array{name?: string, flag?: string, traders?: int}>
     */
    #[Computed]
    public function countryOptions(): array
    {
        if (!$this->isSearching()) {
            return $this->countries;
        }

        $traders = app(TradingUsersQuery::class)->countTradersByCountry(auth()->user(), $this->searchOptions());

        $countries = [];

        foreach ($this->countries as $code => $country) {
            $countries[$code] = [...$country, 'traders' => $traders[$code] ?? 0];
        }

        return $countries;
    }

    private function searchOptions(): ?TradingUsersQueryOption
    {
        if (!$this->isSearching()) {
            return null;
        }

        $options = new TradingUsersQueryOption();
        $options->search = trim($this->q);
        $options->searchElephpantIds = $this->matchingElephpantIds;
        $options->searchUserIds = $this->matchingCollectorIds;

        return $options;
    }

    #[Computed]
    public function users()
    {
        return app(TradingUsersQuery::class)
            ->fetchAll(auth()->user(), $this->searchOptions(), 5, $this->country, true);
    }

    #[Computed]
    public function userCount(): int
    {
        return app(TradingUsersQuery::class)
            ->countTraders(auth()->user(), $this->country, $this->searchOptions());
    }

    public function render(): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
    {
        return view('livewire.trade-user-list');
    }
}
