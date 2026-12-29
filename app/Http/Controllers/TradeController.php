<?php

namespace App\Http\Controllers;

use App\Country;
use App\Queries\MessagesQuery;
use App\Queries\TradingUsersQuery;
use App\Queries\TradingUsersQueryOption;
use App\Search\CollectorSearch;
use App\User;

class TradeController extends Controller
{
    public function index(TradingUsersQuery $query): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
    {
        /** @var User $loggedUser */
        $loggedUser = auth()->user();
        $country = request('country');
        $countries = $this->countriesWithTraders($query->countAllTradersByCountry($loggedUser, app(CollectorSearch::class)), $country);

        return view('trade.index', [
            'users'           => null,
            'country'         => $country,
            'countries'       => $countries,
            'useLivewireList' => true,
        ]);
    }

    public function senders(int $elephpantId, TradingUsersQuery $query, MessagesQuery $mQuery): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
    {
        /** @var User $loggedUser */
        $loggedUser = auth()->user();
        $users = $query->fetchAllOnlyIfHeHasElephpant($loggedUser, $elephpantId);
        $country = request('country');

        $options = new TradingUsersQueryOption();
        $options->withSpareElephpantId = $elephpantId;

        $countries = $this->countriesWithTraders(
            $users !== null ? $query->countTradersByCountry($loggedUser, $options) : [],
            $country
        );

        return view('trade.index', ['users' => $users, 'country' => $country, 'countries' => $countries, 'useLivewireList' => false]);
    }

    public function receivers(int $elephpantId, TradingUsersQuery $query, MessagesQuery $mQuery): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
    {
        /** @var User $loggedUser */
        $loggedUser = auth()->user();
        $users = $query->fetchAllWhoLackElephpant($loggedUser, $elephpantId);
        $country = request('country');

        $options = new TradingUsersQueryOption();
        $options->lackElephpantId = $elephpantId;

        $countries = $this->countriesWithTraders(
            $users !== null ? $query->countTradersByCountry($loggedUser, $options) : [],
            $country
        );

        return view('trade.index', ['users' => $users, 'country' => $country, 'countries' => $countries, 'useLivewireList' => false]);
    }

    /**
     * Countries for the filter with the number of traders in each. The selected country stays in the list
     * even when nobody trades there, so the filter can still show and clear it.
     *
     * @param array<string, int> $tradersByCountry
     *
     * @return array<string, array{name: string, flag: string, traders: int}>
     */
    private function countriesWithTraders(array $tradersByCountry, ?string $selectedCountry): array
    {
        $codes = array_keys($tradersByCountry);

        if ($selectedCountry && !in_array($selectedCountry, $codes, true)) {
            $codes[] = $selectedCountry;
        }

        return collect(Country::forDropdown($codes))
            ->map(fn (array $country, string $code): array => [...$country, 'traders' => $tradersByCountry[$code] ?? 0])
            ->all();
    }
}
