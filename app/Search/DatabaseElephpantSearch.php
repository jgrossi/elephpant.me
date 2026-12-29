<?php

declare(strict_types=1);

namespace App\Search;

use App\Elephpant;
use Illuminate\Database\Eloquent\Builder;

final class DatabaseElephpantSearch implements ElephpantSearch
{
    private const int SUGGESTION_LIMIT = 5;

    public function search(string $query, array $filters = []): ElephpantSearchResult
    {
        $elephpants = Elephpant::query()
            ->when($query !== '', fn (Builder $builder): \Illuminate\Database\Eloquent\Builder => $this->whereMatches($builder, $query))
            ->orderBy('year', 'desc')
            ->orderBy('id', 'desc')
            ->get(['id', 'year', 'color', 'format']);

        $facets = array_fill_keys(self::FILTERS, []);

        foreach (self::FILTERS as $filter) {
            foreach ($elephpants as $elephpant) {
                if ($this->matchesFilters($elephpant, $filters, except: $filter)) {
                    $value = $this->filterValue($elephpant, $filter);
                    $facets[$filter][$value] = ($facets[$filter][$value] ?? 0) + 1;
                }
            }
        }

        $ids = $elephpants
            ->filter(fn (Elephpant $elephpant): bool => $this->matchesFilters($elephpant, $filters))
            ->map(fn (Elephpant $elephpant): int => (int) $elephpant->id)
            ->values()
            ->all();

        return new ElephpantSearchResult($ids, $facets);
    }

    public function suggest(string $query): array
    {
        $query = trim($query);

        if ($query === '') {
            return [];
        }

        return Elephpant::query()
            ->where('name', 'LIKE', '%'.$query.'%')
            ->distinct()
            ->orderBy('name')
            ->limit(self::SUGGESTION_LIMIT + 1)
            ->pluck('name')
            ->reject(fn (string $name): bool => mb_strtolower($name) === mb_strtolower($query))
            ->take(self::SUGGESTION_LIMIT)
            ->map(fn (string $name): array => ['value' => $name, 'highlighted' => e($name)])
            ->values()
            ->all();
    }

    public function similarQueries(string $query): array
    {
        return [];
    }

    /**
     * @param Builder<Elephpant> $builder
     *
     * @return Builder<Elephpant>
     */
    private function whereMatches(Builder $builder, string $query): Builder
    {
        $term = '%'.$query.'%';

        return $builder->where(function (Builder $builder) use ($term): void {
            $builder->where('name', 'LIKE', $term)
                ->orWhere('description', 'LIKE', $term)
                ->orWhere('sponsor', 'LIKE', $term)
                ->orWhere('year', 'LIKE', $term);
        });
    }

    /**
     * Ignores the letter case of the selected values, as BatteryIncluded does.
     *
     * @param array<string, array<int, string>> $filters
     */
    private function matchesFilters(Elephpant $elephpant, array $filters, ?string $except = null): bool
    {
        foreach (self::FILTERS as $filter) {
            $selected = $filters[$filter] ?? [];

            if ($filter === $except || $selected === []) {
                continue;
            }

            if (!in_array(mb_strtolower($this->filterValue($elephpant, $filter)), array_map(fn (string|int $value): string => mb_strtolower((string) $value), $selected), true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param 'years'|'colors'|'sizes' $filter
     */
    private function filterValue(Elephpant $elephpant, string $filter): string
    {
        return match ($filter) {
            'years'  => (string) $elephpant->year,
            'colors' => (string) $elephpant->color,
            'sizes'  => $elephpant->format->value,
        };
    }
}
