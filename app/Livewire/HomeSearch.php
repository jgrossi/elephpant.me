<?php

namespace App\Livewire;

use App\Elephpant;
use App\Search\ElephpantSearch;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Livewire\Component;

/**
 * @property-read EloquentCollection<int, Elephpant> $filteredElephpants
 */
class HomeSearch extends Component
{
    public string $q = '';

    protected $queryString = ['q' => ['except' => '']];

    public function mount(): void
    {
        $this->q = (string) request()->input('q', $this->q);
    }

    public function getFilteredElephpantsProperty()
    {
        $query = Elephpant::query()->orderBy('year', 'desc')->orderBy('id', 'desc');

        if ($this->q === '') {
            return $query->get();
        }

        $ids = app(ElephpantSearch::class)->search($this->q)->ids;
        $positions = array_flip($ids);

        return $query->whereIn('id', $ids)->get()
            ->sortBy(fn (Elephpant $elephpant): int => $positions[$elephpant->id])
            ->values();
    }

    public function clearSearch(): void
    {
        $this->q = '';
    }

    public function render(): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
    {
        return view('livewire.home-search', [
            'elephpants' => $this->filteredElephpants,
        ]);
    }
}
