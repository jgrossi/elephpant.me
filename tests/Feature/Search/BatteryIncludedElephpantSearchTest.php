<?php

declare(strict_types=1);

use App\Elephpant;
use App\Search\BatteryIncludedElephpantSearch;
use App\Search\ElephpantSearch;
use BatteryIncludedSdk\Client\HttpClientInterface;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Search\FakeHttpClient;

beforeEach(function (): void {
    config([
        'batteryincluded.driver'     => 'batteryincluded',
        'batteryincluded.collection' => 'customer.elephpant',
        'batteryincluded.api_key'    => 'secret',
    ]);

    $this->http = new FakeHttpClient();
    $this->app->instance(HttpClientInterface::class, $this->http);
});

test('the batteryincluded driver is resolved when configured', function (): void {
    expect(app(ElephpantSearch::class))->toBeInstanceOf(BatteryIncludedElephpantSearch::class);
});

test('search returns the ids in the order of relevance with the facet counts', function (): void {
    $this->http->respond('/documents/browse', [
        'found' => 2,
        'hits'  => [
            ['document' => ['id' => 'ELEPHPANT-7', 'type' => 'ELEPHPANT']],
            ['document' => ['id' => 'ELEPHPANT-3', 'type' => 'ELEPHPANT']],
            ['document' => ['id' => 'BLOG-9', 'type' => 'BLOG']],
        ],
        'facet_counts' => [
            ['field_name' => '_ELEPHPANT.year', 'type' => 'select', 'counts' => [['value' => '2020', 'count' => 2]]],
            ['field_name' => '_ELEPHPANT.color', 'type' => 'select', 'counts' => [['value' => 'Blue', 'count' => 1], ['value' => 'Pink', 'count' => 1]]],
            ['field_name' => '_ELEPHPANT.name', 'type' => 'select', 'counts' => [['value' => 'Ignored', 'count' => 1]]],
        ],
    ]);

    $result = app(ElephpantSearch::class)->search('blue', ['years' => ['2020'], 'sizes' => ['large']]);

    expect($result->ids)->toBe([7, 3])
        ->and($result->facets)->toBe([
            'years'  => ['2020' => 2],
            'colors' => ['Blue' => 1, 'Pink' => 1],
        ])
        ->and($this->http->requests)->toHaveCount(1)
        ->and($this->http->requests[0]['url'])
        ->toContain('customer.elephpant/documents/browse')
        ->toContain('q=blue')
        ->toContain('f[type][0]=ELEPHPANT')
        ->toContain('f[_ELEPHPANT.year][0]=2020')
        ->toContain('f[_ELEPHPANT.format][0]=large')
        ->toContain('v[locale]=en');
});

test('search collects every page of the result', function (): void {
    $this->http
        ->respond('/documents/browse', ['found' => 251, 'hits' => [['document' => ['id' => 'ELEPHPANT-1']]]])
        ->respond('/documents/browse', ['found' => 251, 'hits' => [['document' => ['id' => 'ELEPHPANT-2']]]]);

    expect(app(ElephpantSearch::class)->search('')->ids)->toBe([1, 2])
        ->and($this->http->requests)->toHaveCount(2)
        ->and($this->http->requests[1]['url'])->toContain('page=2');
});

test('search falls back to the database when the api answers with an error', function (): void {
    Log::spy();
    $alpha = Elephpant::factory()->create(['name' => 'Alpha Elephant']);
    Elephpant::factory()->create(['name' => 'Beta Elephant']);
    $this->http->respond('/documents/browse', ['message' => 'Unauthorized'], 401);

    expect(app(ElephpantSearch::class)->search('Alpha')->ids)->toBe([$alpha->id]);
    Log::shouldHaveReceived('warning')->once();
});

test('search falls back to the database when the api cannot be reached', function (): void {
    Log::spy();
    $alpha = Elephpant::factory()->create(['name' => 'Alpha Elephant']);
    $this->http->fail('/documents/browse');

    expect(app(ElephpantSearch::class)->search('Alpha')->ids)->toBe([$alpha->id]);
    Log::shouldHaveReceived('warning')->once();
});

test('suggest returns escaped completions and skips the typed query', function (): void {
    $this->http->respond('/documents/suggest', [
        [
            'kind' => 'query-completion',
            'hits' => [
                ['value' => 'syl', 'highlighted' => '<mark>syl</mark>'],
                ['value' => 'sylius', 'highlighted' => '<mark>syl</mark>ius<script>'],
                ['value' => 'sylius', 'highlighted' => 'duplicate'],
                ['value' => 'sylius pink', 'highlighted' => ''],
            ],
        ],
    ]);

    expect(app(ElephpantSearch::class)->suggest('syl'))->toBe([
        ['value' => 'sylius', 'highlighted' => '<mark>syl</mark>ius&lt;script&gt;'],
        ['value' => 'sylius pink', 'highlighted' => 'sylius pink'],
    ])->and($this->http->requests[0]['url'])->toContain('f[type][0]=ELEPHPANT');
});

test('suggest falls back to the database when the api fails', function (): void {
    Log::spy();
    Elephpant::factory()->create(['name' => 'Sylius Pink']);
    $this->http->respond('/documents/suggest', 'Server Error', 500);

    expect(app(ElephpantSearch::class)->suggest('syl'))->toBe([
        ['value' => 'Sylius Pink', 'highlighted' => 'Sylius Pink'],
    ]);
});

test('similar queries are returned without the typed query', function (): void {
    $this->http->respond('/documents/similar-search', [
        'searches' => [
            ['q' => 'symfony', 'count' => 12, 'hits' => 4],
            ['q' => 'symfny', 'count' => 1, 'hits' => 0],
            ['q' => '', 'count' => 1, 'hits' => 0],
        ],
    ]);

    expect(app(ElephpantSearch::class)->similarQueries('symfny'))->toBe(['symfony']);
});

test('similar queries are empty when the api fails', function (): void {
    Log::spy();
    $this->http->fail('/documents/similar-search');

    expect(app(ElephpantSearch::class)->similarQueries('symfny'))->toBe([]);
});
