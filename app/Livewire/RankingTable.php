<?php

namespace App\Livewire;

use App\Country;
use App\Queries\RankedUsersQuery;
use App\Search\CollectorSearch;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * @property-read array<string, array{name: string, flag: string, collectors: int}> $countries
 * @property-read Collection<int, \App\User> $users
 */
class RankingTable extends Component
{
    public string $country = '';

    protected $queryString = ['country' => ['except' => '']];

    public function mount(): void
    {
        $this->country = (string) request()->input('country', '');
    }

    public function selectCountry(string $code): void
    {
        $this->country = $code;
    }

    public function getCountriesProperty(): array
    {
        $collectors = app(CollectorSearch::class)->countByCountry();

        return collect(Country::forDropdown(array_keys($collectors)))
            ->map(fn (array $country, string $code): array => [...$country, 'collectors' => $collectors[$code] ?? 0])
            ->all();
    }

    public function getUsersProperty(): Collection
    {
        return app(RankedUsersQuery::class)->fetchAll($this->country ?: null);
    }

    public function render(): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
    {
        return view('livewire.ranking-table', [
            'countries' => $this->countries,
            'users'     => $this->users,
        ]);
    }
}
