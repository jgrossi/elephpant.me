<?php

namespace App\Livewire;

use App\Elephpant;
use App\Search\CollectorSearch;
use App\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Defer;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * @property-read Collection<int, int> $quantities
 * @property-read EloquentCollection<int, Elephpant> $missing
 * @property-read array<int, int> $givers
 * @property-read Collection<int, Elephpant> $slides
 */
#[Defer]
class MissingElephpants extends Component
{
    private const int SLIDE_LIMIT = 20;

    /**
     * @return Collection<int, int> quantity per elePHPant id of the signed-in user
     */
    #[Computed]
    public function quantities(): Collection
    {
        $user = Auth::user();

        return $user instanceof User ? $user->elephpantsWithQuantity() : collect();
    }

    /**
     * @return EloquentCollection<int, Elephpant>
     */
    #[Computed]
    public function missing(): EloquentCollection
    {
        if (!Auth::check()) {
            return new EloquentCollection();
        }

        return Elephpant::query()
            ->whereNotIn('id', $this->quantities->keys())
            ->orderBy('year', 'desc')
            ->orderBy('id', 'desc')
            ->get();
    }

    /**
     * Whether the user has doubles to offer, which decides what the number on a slide means.
     */
    public function canTrade(): bool
    {
        return $this->quantities->contains(fn (int $quantity): bool => $quantity > 1);
    }

    /**
     * Collectors who could give each missing elePHPant. Memoized per request because it may be answered by a
     * remote search service.
     *
     * @return array<int, int>
     */
    #[Computed]
    public function givers(): array
    {
        if ($this->missing->isEmpty()) {
            return [];
        }

        return app(CollectorSearch::class)->countGiversByElephpant(
            $this->missing->modelKeys(),
            $this->quantities->filter(fn (int $quantity): bool => $quantity > 1)->keys()->all(),
        );
    }

    /**
     * The missing elePHPants easiest to get first: by the number of collectors who can give them, then newest.
     *
     * @return Collection<int, Elephpant>
     */
    #[Computed]
    public function slides(): Collection
    {
        $givers = $this->givers;

        return $this->missing
            ->sortByDesc(fn (Elephpant $elephpant): int => $givers[$elephpant->id] ?? 0)
            ->take(self::SLIDE_LIMIT)
            ->values();
    }

    /**
     * The herd editor announces every change, so an elePHPant that was just added leaves the slider.
     */
    #[On('refreshStats')]
    public function refresh(): void
    {
        unset($this->quantities, $this->missing, $this->givers, $this->slides);
    }

    public function placeholder(): \Illuminate\Contracts\View\View
    {
        return view('livewire.placeholders.missing-elephpants-skeleton');
    }

    public function render(): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
    {
        return view('livewire.missing-elephpants', [
            'slides'       => $this->slides,
            'givers'       => $this->givers,
            'missingCount' => $this->missing->count(),
            'canTrade'     => $this->canTrade(),
        ]);
    }
}
