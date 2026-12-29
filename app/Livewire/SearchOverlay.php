<?php

namespace App\Livewire;

use App\Elephpant;
use App\Search\CollectorSearch;
use App\Search\ElephpantSearch;
use App\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * @property-read array<int, int> $matchingIds
 * @property-read Collection<int, Elephpant> $results
 * @property-read Collection<int, User> $collectors
 * @property-read Collection<int, User> $traders
 * @property-read array<int, array{value: string, highlighted: string}> $suggestions
 * @property-read array<int, string> $similarQueries
 */
class SearchOverlay extends Component
{
    private const int MIN_QUERY_LENGTH = 2;

    private const int RESULT_LIMIT = 6;

    private const int COLLECTOR_LIMIT = 4;

    private const int TRADER_LIMIT = 4;

    public string $q = '';

    public function isSearching(): bool
    {
        return mb_strlen(trim($this->q)) >= self::MIN_QUERY_LENGTH;
    }

    /**
     * Ids of every match, best first. Memoized per request because it may be answered by a remote search service.
     *
     * @return array<int, int>
     */
    #[Computed]
    public function matchingIds(): array
    {
        if (!$this->isSearching()) {
            return [];
        }

        return app(ElephpantSearch::class)->search(trim($this->q))->ids;
    }

    /**
     * @return Collection<int, Elephpant>
     */
    #[Computed]
    public function results(): Collection
    {
        $ids = array_slice($this->matchingIds, 0, self::RESULT_LIMIT);
        $positions = array_flip($ids);

        return Elephpant::query()
            ->whereIn('id', $ids)
            ->get()
            ->sortBy(fn (Elephpant $elephpant): int => $positions[$elephpant->id])
            ->values();
    }

    /**
     * Collectors matching the search. The herd must still be public now, whatever the search index says.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function collectors(): Collection
    {
        if (!$this->isSearching()) {
            return collect();
        }

        $ids = app(CollectorSearch::class)->search(trim($this->q), self::COLLECTOR_LIMIT);
        $positions = array_flip($ids);

        return User::query()
            ->public()
            ->whereIn('id', $ids)
            ->get()
            ->sortBy(fn (User $user): int => $positions[$user->id])
            ->values();
    }

    /**
     * Collectors who could give the signed-in user one of the matching elePHPants: they have a double of one the
     * user does not own, and the user has a double of something they are missing. Each comes with the matching
     * doubles in `elephpantsToTrade`.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function traders(): Collection
    {
        $user = Auth::user();

        if (!$user instanceof User || $this->matchingIds === []) {
            return collect();
        }

        $quantities = $user->elephpantsWithQuantity();
        $wanted = array_values(array_diff($this->matchingIds, $quantities->keys()->all()));
        $spare = $quantities->filter(fn (int $quantity): bool => $quantity > 1)->keys()->all();

        $ids = app(CollectorSearch::class)->findTraders($wanted, $spare, self::TRADER_LIMIT);
        $positions = array_flip($ids);

        return User::query()
            ->public()
            ->whereIn('id', $ids)
            ->with(['elephpantsToTrade' => fn ($elephpants) => $elephpants->whereIn('elephpants.id', $wanted)])
            ->get()
            ->filter(fn (User $trader): bool => $trader->elephpantsToTrade->isNotEmpty())
            ->sortBy(fn (User $trader): int => $positions[$trader->id])
            ->values();
    }

    /**
     * @return array<int, array{value: string, highlighted: string}>
     */
    #[Computed]
    public function suggestions(): array
    {
        if (!$this->isSearching()) {
            return [];
        }

        return app(ElephpantSearch::class)->suggest($this->q);
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function similarQueries(): array
    {
        if (!$this->isSearching() || $this->matchingIds !== []) {
            return [];
        }

        return app(ElephpantSearch::class)->similarQueries($this->q);
    }

    public function applySuggestion(string $value): void
    {
        $this->q = $value;
    }

    public function showAllResults(): void
    {
        if (trim($this->q) === '') {
            return;
        }

        $this->redirectRoute('elephpants.index', ['q' => trim($this->q)], navigate: true);
    }

    public function render(): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
    {
        return view('livewire.search-overlay', [
            'isSearching'    => $this->isSearching(),
            'results'        => $this->results,
            'collectors'     => $this->collectors,
            'traders'        => $this->traders,
            'totalResults'   => count($this->matchingIds),
            'suggestions'    => $this->suggestions,
            'similarQueries' => $this->similarQueries,
            'hasTwoColumns'  => $this->results->isNotEmpty() && ($this->traders->isNotEmpty() || $this->collectors->isNotEmpty()),
        ]);
    }
}
