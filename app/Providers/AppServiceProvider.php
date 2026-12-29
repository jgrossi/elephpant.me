<?php

declare(strict_types=1);

namespace App\Providers;

use App\ElephpantUser;
use App\Observers\ElephpantUserObserver;
use App\Observers\UserObserver;
use App\Queries\TradingUsersQuery;
use App\Search\BatteryIncludedCollectorSearch;
use App\Search\BatteryIncludedElephpantSearch;
use App\Search\CollectorSearch;
use App\Search\DatabaseCollectorSearch;
use App\Search\DatabaseElephpantSearch;
use App\Search\ElephpantSearch;
use App\User;
use BatteryIncludedSdk\Client\ApiClient;
use BatteryIncludedSdk\Client\CurlHttpClient;
use BatteryIncludedSdk\Client\HttpClientInterface;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    #[\Override]
    public function register(): void
    {
        $this->app->singleton(TradingUsersQuery::class);

        $this->app->bind(HttpClientInterface::class, fn (): HttpClientInterface => new CurlHttpClient(
            readTimeout: (float) config('batteryincluded.read_timeout'),
            connectTimeout: (float) config('batteryincluded.connect_timeout'),
        ));

        $this->app->singleton(ApiClient::class, fn (Application $app): ApiClient => new ApiClient(
            $app->make(HttpClientInterface::class),
            (string) config('batteryincluded.base_url'),
            (string) config('batteryincluded.collection'),
            (string) config('batteryincluded.api_key'),
        ));

        $this->app->bind(ElephpantSearch::class, fn (Application $app): ElephpantSearch => $app->make(
            config('batteryincluded.driver') === 'batteryincluded'
                ? BatteryIncludedElephpantSearch::class
                : DatabaseElephpantSearch::class
        ));

        $this->app->bind(CollectorSearch::class, fn (Application $app): CollectorSearch => $app->make(
            config('batteryincluded.driver') === 'batteryincluded'
                ? BatteryIncludedCollectorSearch::class
                : DatabaseCollectorSearch::class
        ));
    }

    public function boot(): void
    {
        User::observe(UserObserver::class);
        ElephpantUser::observe(ElephpantUserObserver::class);

        $this->configureRateLimiting();
    }

    /**
     * The API is unauthenticated, so the caller's address is the only thing to key on.
     * Going over the limit is answered in JSON rather than in the HTML error page a
     * browser would want.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(config('api.rate_limit'))
            ->by($request->ip())
            ->response(fn (Request $request, array $headers) => response()->json([
                'message' => 'Too many requests. Wait the number of seconds in the Retry-After header.',
            ], 429, $headers)));
    }
}
