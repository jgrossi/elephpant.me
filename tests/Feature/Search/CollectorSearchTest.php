<?php

declare(strict_types=1);

use App\Jobs\SyncCollectorSearchDocument;
use App\Search\BatteryIncludedCollectorSearch;
use App\Search\CollectorSearch;
use App\Search\DatabaseCollectorSearch;
use App\User;
use BatteryIncludedSdk\Client\HttpClientInterface;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Search\FakeHttpClient;

function useBatteryIncludedCollectors(): FakeHttpClient
{
    config([
        'batteryincluded.driver'     => 'batteryincluded',
        'batteryincluded.collection' => 'customer.elephpant',
        'batteryincluded.api_key'    => 'secret',
    ]);

    $http = new FakeHttpClient();
    app()->instance(HttpClientInterface::class, $http);

    return $http;
}

test('the database driver finds public collectors by name and username', function (): void {
    $byName = User::factory()->create(['name' => 'Anna Needle', 'username' => 'anna']);
    $byUsername = User::factory()->create(['name' => 'Bert', 'username' => 'needle-fan']);
    User::factory()->create(['name' => 'Needle Private', 'username' => 'private'])->forceFill(['is_public' => false])->save();
    User::factory()->create(['name' => 'Other', 'username' => 'other']);

    expect(app(CollectorSearch::class))->toBeInstanceOf(DatabaseCollectorSearch::class)
        ->and(app(CollectorSearch::class)->search('needle'))->toBe([$byName->id, $byUsername->id])
        ->and(app(CollectorSearch::class)->search('needle', 1))->toBe([$byName->id])
        ->and(app(CollectorSearch::class)->search(' '))->toBe([]);
});

test('the batteryincluded driver returns the collector ids in the order of relevance', function (): void {
    $http = useBatteryIncludedCollectors();
    $http->respond('/documents/browse', [
        'found' => 2,
        'hits'  => [
            ['document' => ['id' => 'COLLECTOR-42']],
            ['document' => ['id' => 'ELEPHPANT-7']],
            ['document' => ['id' => 'COLLECTOR-5']],
        ],
    ]);

    expect(app(CollectorSearch::class))->toBeInstanceOf(BatteryIncludedCollectorSearch::class)
        ->and(app(CollectorSearch::class)->search('teilng', 4))->toBe([42, 5])
        ->and($http->requests[0]['url'])
        ->toContain('q=teilng')
        ->toContain('f[type][0]=COLLECTOR')
        ->toContain('per_page=4');
});

test('the batteryincluded driver falls back to the database when the api fails', function (): void {
    Log::spy();
    $http = useBatteryIncludedCollectors();
    Queue::fake();
    $user = User::factory()->create(['name' => 'Anna Needle']);
    $http->respond('/documents/browse', 'Server Error', 500);

    expect(app(CollectorSearch::class)->search('needle'))->toBe([$user->id]);

    $http->fail('/documents/browse');
});

test('saving a user syncs the collector only while batteryincluded is used', function (): void {
    Queue::fake();

    $user = User::query()->findOrFail(User::factory()->create()->id);
    Queue::assertNothingPushed();

    useBatteryIncludedCollectors();

    $user->update(['x_handle' => 'unrelated']);
    Queue::assertNothingPushed();

    $user->update(['name' => 'New Name']);
    Queue::assertPushed(SyncCollectorSearchDocument::class, fn (SyncCollectorSearchDocument $job): bool => $job->userId === $user->id);

    $user->delete();
    Queue::assertPushed(SyncCollectorSearchDocument::class, 2);
});

test('the sync job stores a public collector without the email address', function (): void {
    $user = User::factory()->create(['name' => 'Thomas Example', 'username' => 'teiling88', 'country_code' => 'DEU', 'email' => 'secret@example.com']);
    $http = useBatteryIncludedCollectors();
    $http->respond('/documents/import', [['id' => 'COLLECTOR-'.$user->id, 'success' => true]]);

    SyncCollectorSearchDocument::dispatchSync($user->id);

    expect($http->requests)->toHaveCount(1)
        ->and($http->requests[0]['data'])->not->toContain('secret@example.com')
        ->and(json_decode(trim($http->requests[0]['data']), true))->toBe([
            'id'         => 'COLLECTOR-'.$user->id,
            'type'       => 'COLLECTOR',
            '_COLLECTOR' => [
                'name'       => 'Thomas Example',
                'shopUrl'    => 'http://localhost/herd/teiling88',
                'username'   => 'teiling88',
                'country'    => 'DEU',
                'collecting' => 'no',
                'doubles'    => [],
                'missing'    => [],
            ],
        ]);
});

test('the sync job removes a collector whose herd is private or whose account is gone', function (): void {
    $user = User::factory()->create();
    $user->forceFill(['is_public' => false])->save();
    $http = useBatteryIncludedCollectors();
    $http->respond('/documents/delete', []);

    SyncCollectorSearchDocument::dispatchSync($user->id);
    SyncCollectorSearchDocument::dispatchSync(999999);

    expect($http->requests)->toHaveCount(2)
        ->and($http->requests[0]['method'])->toBe('DELETE')
        ->and($http->requests[0]['data'])->toBe('["COLLECTOR-'.$user->id.'"]')
        ->and($http->requests[1]['data'])->toBe('["COLLECTOR-999999"]');
});

test('the sync job survives a failing api', function (): void {
    Log::spy();
    $user = User::factory()->create();
    $http = useBatteryIncludedCollectors();
    $http->fail('/documents/import');

    SyncCollectorSearchDocument::dispatchSync($user->id);

    Log::shouldHaveReceived('warning')->once();
});

function collectorsPerCountryScenario(): void
{
    $elephpant = App\Elephpant::factory()->create();

    foreach (['DEU', 'DEU', 'GBR'] as $country) {
        User::factory()->create(['country_code' => $country])->elephpants()->attach($elephpant->id, ['quantity' => 1]);
    }

    User::factory()->create(['country_code' => 'DEU']);
    $private = User::factory()->create(['country_code' => 'GBR']);
    $private->elephpants()->attach($elephpant->id, ['quantity' => 1]);
    $private->forceFill(['is_public' => false])->save();
}

test('the database driver counts the public collectors with a herd per country', function (): void {
    collectorsPerCountryScenario();

    expect(app(CollectorSearch::class)->countByCountry())->toEqualCanonicalizing(['DEU' => 2, 'GBR' => 1]);
});

test('the batteryincluded driver reads the collectors per country from the country facet', function (): void {
    $http = useBatteryIncludedCollectors();
    $http->respond('/documents/browse', [
        'found'        => 3,
        'hits'         => [],
        'facet_counts' => [
            ['field_name' => '_COLLECTOR.collecting', 'type' => 'select', 'counts' => [['value' => 'yes', 'count' => 3]]],
            ['field_name' => '_COLLECTOR.country', 'type' => 'select', 'counts' => [['value' => 'DEU', 'count' => 2], ['value' => 'GBR', 'count' => 1], ['value' => '', 'count' => 4]]],
        ],
    ]);

    expect(app(CollectorSearch::class)->countByCountry())->toBe(['DEU' => 2, 'GBR' => 1])
        ->and($http->requests[0]['url'])
        ->toContain('f[type][0]=COLLECTOR')
        ->toContain('f[_COLLECTOR.collecting][0]=yes');
});

test('the batteryincluded driver counts in the database when the country facet is missing or the api fails', function (string $case): void {
    Log::spy();
    Queue::fake();
    collectorsPerCountryScenario();
    $http = useBatteryIncludedCollectors();

    match ($case) {
        'no facet'      => $http->respond('/documents/browse', ['found' => 3, 'hits' => [], 'facet_counts' => []]),
        'error'         => $http->respond('/documents/browse', 'Server Error', 500),
        'network error' => $http->fail('/documents/browse'),
    };

    expect(app(CollectorSearch::class)->countByCountry())->toEqualCanonicalizing(['DEU' => 2, 'GBR' => 1]);
    Log::shouldHaveReceived('warning')->once();
})->with(['no facet', 'error', 'network error']);

test('the collector is synced when what the herd owns or has double changes', function (): void {
    Queue::fake();
    $user = User::query()->findOrFail(User::factory()->create()->id);
    $first = App\Elephpant::factory()->create();
    $second = App\Elephpant::factory()->create();

    $user->adopt($first, 1);
    Queue::assertNothingPushed();

    useBatteryIncludedCollectors();

    $user->adopt($second, 1);
    Queue::assertPushed(SyncCollectorSearchDocument::class, 1);

    $user->adopt($second, 2);
    Queue::assertPushed(SyncCollectorSearchDocument::class, 2);

    $user->adopt($second, 3);
    $user->adopt($second, 5);
    Queue::assertPushed(SyncCollectorSearchDocument::class, 2);

    $user->adopt($second, 1);
    Queue::assertPushed(SyncCollectorSearchDocument::class, 3);

    $user->adopt($second, 0);
    Queue::assertPushed(SyncCollectorSearchDocument::class, 4);

    $user->adopt($second, 0);
    Queue::assertPushed(SyncCollectorSearchDocument::class, 4);
});

test('the sync job tells whether the collector has a herd', function (): void {
    $user = User::factory()->create();
    $user->elephpants()->attach(App\Elephpant::factory()->create()->id, ['quantity' => 1]);
    $http = useBatteryIncludedCollectors();
    $http->respond('/documents/import', []);

    SyncCollectorSearchDocument::dispatchSync($user->id);

    expect(json_decode(trim($http->requests[0]['data']), true)['_COLLECTOR']['collecting'])->toBe('yes');
});

test('the sync job exports the trading status as doubles and missing elephpants', function (): void {
    $single = App\Elephpant::factory()->create();
    $double = App\Elephpant::factory()->create();
    $missing = App\Elephpant::factory()->create();
    $user = User::factory()->create();
    $user->elephpants()->attach($single->id, ['quantity' => 1]);
    $user->elephpants()->attach($double->id, ['quantity' => 3]);
    $http = useBatteryIncludedCollectors();
    $http->respond('/documents/import', []);

    SyncCollectorSearchDocument::dispatchSync($user->id);

    $document = json_decode(trim($http->requests[0]['data']), true)['_COLLECTOR'];

    expect($document['doubles'])->toBe([(string) $double->id])
        ->and($document['missing'])->toBe([(string) $missing->id])
        ->and($document['collecting'])->toBe('yes');
});

function tradersPerCountryScenario(): array
{
    $mine = App\Elephpant::factory()->create();
    $theirs = App\Elephpant::factory()->create();
    $other = App\Elephpant::factory()->create();

    $me = User::factory()->create(['country_code' => 'NLD']);
    $me->elephpants()->attach($mine->id, ['quantity' => 2]);

    $trader = fn (string $country, array $herd) => tap(User::factory()->create(['country_code' => $country]), function (User $user) use ($herd): void {
        foreach ($herd as $elephpantId => $quantity) {
            $user->elephpants()->attach($elephpantId, ['quantity' => $quantity]);
        }
    });

    $trader('DEU', [$theirs->id => 2]);
    $trader('DEU', [$other->id => 3]);
    $trader('GBR', [$theirs->id => 2]);
    $trader('GBR', [$theirs->id => 1]);
    $trader('BRA', [$theirs->id => 2, $mine->id => 1]);
    $private = $trader('BRA', [$theirs->id => 2]);
    $private->forceFill(['is_public' => false])->save();

    return ['me' => $me, 'wanted' => [$theirs->id, $other->id], 'spare' => [$mine->id]];
}

test('the database driver counts the public traders per country', function (): void {
    $scenario = tradersPerCountryScenario();
    $search = app(CollectorSearch::class);

    expect($search->countTradersByCountry($scenario['wanted'], $scenario['spare']))->toEqualCanonicalizing(['DEU' => 2, 'GBR' => 1])
        ->and($search->countTradersByCountry([], $scenario['spare']))->toBe([])
        ->and($search->countTradersByCountry($scenario['wanted'], []))->toBe([]);
});

test('the batteryincluded driver asks for the traders per country with the doubles and missing filters', function (): void {
    $http = useBatteryIncludedCollectors();
    $http->respond('/documents/browse', [
        'found'        => 3,
        'hits'         => [],
        'facet_counts' => [
            ['field_name' => '_COLLECTOR.country', 'type' => 'select', 'counts' => [['value' => 'DEU', 'count' => 2], ['value' => 'GBR', 'count' => 1]]],
        ],
    ]);

    expect(app(CollectorSearch::class)->countTradersByCountry([7, 9], [3]))->toBe(['DEU' => 2, 'GBR' => 1])
        ->and($http->requests[0]['url'])
        ->toContain('f[type][0]=COLLECTOR')
        ->toContain('f[_COLLECTOR.doubles][0]=7')
        ->toContain('f[_COLLECTOR.doubles][1]=9')
        ->toContain('f[_COLLECTOR.missing][0]=3')
        ->and(app(CollectorSearch::class)->countTradersByCountry([], [3]))->toBe([])
        ->and($http->requests)->toHaveCount(1);
});

test('the batteryincluded driver reports no traders without asking the database when nothing matches', function (): void {
    tradersPerCountryScenario();
    $http = useBatteryIncludedCollectors();
    $http->respond('/documents/browse', ['found' => 0, 'hits' => [], 'facet_counts' => []]);

    expect(app(CollectorSearch::class)->countTradersByCountry([7], [3]))->toBe([]);
});

test('the batteryincluded driver counts the traders in the database when the api fails', function (): void {
    Log::spy();
    Queue::fake();
    $scenario = tradersPerCountryScenario();
    $http = useBatteryIncludedCollectors();
    $http->respond('/documents/browse', 'Request-URI Too Long', 414);

    expect(app(CollectorSearch::class)->countTradersByCountry($scenario['wanted'], $scenario['spare']))->toEqualCanonicalizing(['DEU' => 2, 'GBR' => 1]);
});

test('the trade area adds the traders with a private herd to the ones the search service counts', function (): void {
    $scenario = tradersPerCountryScenario();
    $this->actingAs($scenario['me']);
    $query = app(App\Queries\TradingUsersQuery::class);

    expect($query->countAllTradersByCountry($scenario['me'], app(CollectorSearch::class)))->toEqualCanonicalizing(['DEU' => 2, 'GBR' => 1, 'BRA' => 1])
        ->and($query->countAllTradersByCountry($scenario['me'], app(CollectorSearch::class)))->toEqualCanonicalizing($query->countTradersByCountry($scenario['me']));

    $withoutDoubles = User::factory()->create();

    expect($query->countAllTradersByCountry($withoutDoubles, app(CollectorSearch::class)))->toBe([]);
});

test('the database driver finds the public traders', function (): void {
    $scenario = tradersPerCountryScenario();
    $search = app(CollectorSearch::class);

    expect($search->findTraders($scenario['wanted'], $scenario['spare']))->toHaveCount(3)
        ->and($search->findTraders($scenario['wanted'], $scenario['spare'], 2))->toHaveCount(2)
        ->and($search->findTraders([], $scenario['spare']))->toBe([])
        ->and($search->findTraders($scenario['wanted'], []))->toBe([]);
});

test('the batteryincluded driver finds the traders with the doubles and missing filters', function (): void {
    $http = useBatteryIncludedCollectors();
    $http->respond('/documents/browse', ['found' => 2, 'hits' => [['document' => ['id' => 'COLLECTOR-11']], ['document' => ['id' => 'COLLECTOR-4']]]]);

    expect(app(CollectorSearch::class)->findTraders([7], [3, 5], 4))->toBe([11, 4])
        ->and($http->requests[0]['url'])
        ->toContain('f[type][0]=COLLECTOR')
        ->toContain('f[_COLLECTOR.doubles][0]=7')
        ->toContain('f[_COLLECTOR.missing][1]=5')
        ->toContain('per_page=4');
});

test('the batteryincluded driver finds the traders in the database when the api fails', function (): void {
    Log::spy();
    Queue::fake();
    $scenario = tradersPerCountryScenario();
    $http = useBatteryIncludedCollectors();
    $http->fail('/documents/browse');

    expect(app(CollectorSearch::class)->findTraders($scenario['wanted'], $scenario['spare']))->toHaveCount(3);
});

test('the sync job fails on a queue so it is retried', function (string $case): void {
    $user = User::factory()->create();
    $http = useBatteryIncludedCollectors();

    match ($case) {
        'error'         => $http->respond('/documents/import', ['message' => 'Unavailable'], 503),
        'network error' => $http->fail('/documents/import'),
    };

    $job = (new SyncCollectorSearchDocument($user->id))->withFakeQueueInteractions();

    expect(fn () => app()->call([$job, 'handle']))->toThrow(RuntimeException::class, 'BatteryIncluded sync of collector '.$user->id.' failed')
        ->and($job->tries)->toBe(5)
        ->and($job->backoff())->toBe([10, 60, 300, 900]);
})->with(['error', 'network error']);

test('the sync job succeeds on a queue without retrying', function (): void {
    $user = User::factory()->create();
    $http = useBatteryIncludedCollectors();
    $http->respond('/documents/import', []);

    $job = (new SyncCollectorSearchDocument($user->id))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    $job->assertNotFailed()->assertNotReleased();
    expect($http->requests)->toHaveCount(1);
});

test('the catalogue import that ends with the full sync is scheduled twice a day', function (): void {
    $events = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->filter(fn ($event): bool => str_contains((string) $event->command, 'elephpants:read'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('0 1,13 * * *');
});

test('the batteryincluded driver reads the givers per elephpant from the doubles facet', function (): void {
    $http = useBatteryIncludedCollectors();
    $http->respond('/documents/browse', [
        'found'        => 9,
        'hits'         => [],
        'facet_counts' => [
            ['field_name' => '_COLLECTOR.doubles', 'type' => 'select', 'counts' => [['value' => '7', 'count' => 4], ['value' => '8', 'count' => 2], ['value' => '9', 'count' => 6]]],
        ],
    ]);

    $search = app(CollectorSearch::class);

    expect($search->countGiversByElephpant([7, 8, 55], [3]))->toBe([7 => 4, 8 => 2])
        ->and($http->requests[0]['url'])->toContain('f[_COLLECTOR.missing][0]=3')->not->toContain('collecting')
        ->and($search->countGiversByElephpant([9], []))->toBe([9 => 6])
        ->and($http->requests[1]['url'])->toContain('f[_COLLECTOR.collecting][0]=yes')->not->toContain('missing')
        ->and($search->countGiversByElephpant([], [3]))->toBe([]);
});

test('the batteryincluded driver counts the givers in the database without a doubles facet', function (): void {
    Log::spy();
    Queue::fake();
    $scenario = tradersPerCountryScenario();
    $http = useBatteryIncludedCollectors();
    $http->respond('/documents/browse', ['found' => 4, 'hits' => [], 'facet_counts' => []]);

    expect(app(CollectorSearch::class)->countGiversByElephpant($scenario['wanted'], $scenario['spare']))
        ->toBe([$scenario['wanted'][0] => 2, $scenario['wanted'][1] => 1]);
    Log::shouldHaveReceived('warning')->once();
});
