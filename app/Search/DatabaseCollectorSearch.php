<?php

declare(strict_types=1);

namespace App\Search;

use App\Elephpant;
use App\User;
use Illuminate\Database\Eloquent\Builder;

final class DatabaseCollectorSearch implements CollectorSearch
{
    public function search(string $query, int $limit = 20): array
    {
        $query = trim($query);

        if ($query === '') {
            return [];
        }

        $term = '%'.$query.'%';

        return User::query()
            ->public()
            ->where(function (Builder $builder) use ($term): void {
                $builder->where('name', 'LIKE', $term)
                    ->orWhere('username', 'LIKE', $term);
            })
            ->orderBy('name')
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    public function countByCountry(): array
    {
        return User::query()
            ->public()
            ->has('elephpants')
            ->whereNotNull('country_code')
            ->where('country_code', '<>', '')
            ->select('country_code')
            ->selectRaw('COUNT(*) AS collectors')
            ->groupBy('country_code')
            ->pluck('collectors', 'country_code')
            ->map(fn (mixed $collectors): int => (int) $collectors)
            ->all();
    }

    public function countTradersByCountry(array $wantedElephpantIds, array $spareElephpantIds): array
    {
        if ($wantedElephpantIds === [] || $spareElephpantIds === []) {
            return [];
        }

        return $this->tradersQuery($wantedElephpantIds, $spareElephpantIds)
            ->whereNotNull('country_code')
            ->where('country_code', '<>', '')
            ->select('country_code')
            ->selectRaw('COUNT(*) AS traders')
            ->groupBy('country_code')
            ->pluck('traders', 'country_code')
            ->map(fn (mixed $traders): int => (int) $traders)
            ->all();
    }

    public function findTraders(array $wantedElephpantIds, array $spareElephpantIds, int $limit = 20): array
    {
        if ($wantedElephpantIds === [] || $spareElephpantIds === []) {
            return [];
        }

        return $this->tradersQuery($wantedElephpantIds, $spareElephpantIds)
            ->orderBy('name')
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    public function countGiversByElephpant(array $wantedElephpantIds, array $spareElephpantIds): array
    {
        if ($wantedElephpantIds === []) {
            return [];
        }

        return Elephpant::query()
            ->whereIn('id', $wantedElephpantIds)
            ->withCount(['users as givers' => function (Builder $users) use ($spareElephpantIds): void {
                $users->where('users.is_public', true)->where('elephpant_user.quantity', '>', 1);

                if ($spareElephpantIds !== []) {
                    $users->has('elephpants', '<', count($spareElephpantIds), 'and', fn (Builder $elephpants) => $elephpants->whereIn('elephpants.id', $spareElephpantIds));
                }
            }])
            ->get(['id'])
            ->mapWithKeys(fn (Elephpant $elephpant): array => [(int) $elephpant->id => (int) $elephpant->getAttribute('givers')])
            ->filter(fn (int $givers): bool => $givers > 0)
            ->all();
    }

    /**
     * @param array<int, int> $wantedElephpantIds
     * @param array<int, int> $spareElephpantIds
     *
     * @return Builder<User>
     */
    private function tradersQuery(array $wantedElephpantIds, array $spareElephpantIds): Builder
    {
        return User::query()
            ->public()
            ->whereHas('elephpantsToTrade', fn (Builder $elephpants) => $elephpants->whereIn('elephpants.id', $wantedElephpantIds))
            ->has('elephpants', '<', count($spareElephpantIds), 'and', fn (Builder $elephpants) => $elephpants->whereIn('elephpants.id', $spareElephpantIds));
    }
}
