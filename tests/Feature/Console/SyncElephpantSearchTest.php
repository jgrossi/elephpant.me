<?php

declare(strict_types=1);

use App\Elephpant;
use App\Format;
use BatteryIncludedSdk\Client\HttpClientInterface;
use Tests\Feature\Search\FakeHttpClient;

beforeEach(function (): void {
    config([
        'batteryincluded.collection' => 'customer.elephpant',
        'batteryincluded.api_key'    => 'secret',
    ]);

    $this->http = new FakeHttpClient();
    $this->app->instance(HttpClientInterface::class, $this->http);
});

test('sync replaces the collection with every elephpant', function (): void {
    Elephpant::factory()->create([
        'id'          => 12,
        'name'        => 'Original Blue',
        'description' => 'First Blue',
        'sponsor'     => 'Nexen',
        'year'        => 2007,
        'color'       => 'Blue',
        'format'      => Format::Large,
        'image'       => '12-original-blue.jpg',
    ]);
    $this->http->respond('/documents/import', [['id' => 'ELEPHPANT-12', 'success' => true]]);

    $this->artisan('elephpants:sync-search')
        ->expectsOutputToContain('Synced 1 elePHPants and 0 collectors')
        ->assertSuccessful();

    expect($this->http->requests)->toHaveCount(1)
        ->and($this->http->requests[0]['method'])->toBe('POST')
        ->and(json_decode(trim($this->http->requests[0]['data']), true))->toMatchArray([
            'id'         => 'ELEPHPANT-12',
            'type'       => 'ELEPHPANT',
            '_ELEPHPANT' => [
                'name'        => 'Original Blue',
                'description' => 'First Blue',
                'imageUrl'    => 'http://localhost/storage/elephpants/12-original-blue.jpg',
                'shopUrl'     => 'http://localhost/species#elephpant-12',
                'sponsor'     => 'Nexen',
                'year'        => '2007',
                'color'       => 'Blue',
                'format'      => 'large',
            ],
        ]);
});

test('sync fails without credentials', function (): void {
    config(['batteryincluded.api_key' => '']);
    Elephpant::factory()->create();

    $this->artisan('elephpants:sync-search')->assertFailed();

    expect($this->http->requests)->toBe([]);
});

test('sync does not empty the collection when there are no elephpants', function (): void {
    $this->artisan('elephpants:sync-search')->assertFailed();

    expect($this->http->requests)->toBe([]);
});

test('sync fails when the api rejects the import', function (): void {
    Elephpant::factory()->create();
    $this->http->respond('/documents/import', ['message' => 'Unauthorized'], 401);

    $this->artisan('elephpants:sync-search')
        ->expectsOutputToContain('Sync failed with status 401')
        ->assertFailed();
});

test('sync fails when single documents are rejected', function (): void {
    Elephpant::factory()->create(['id' => 5]);
    $this->http->respond('/documents/import', [['id' => 'ELEPHPANT-5', 'success' => false, 'error' => 'Bad field']]);

    $this->artisan('elephpants:sync-search')
        ->expectsOutputToContain('1 of 1 documents were rejected')
        ->assertFailed();
});

test('sync fails when the api cannot be reached', function (): void {
    Elephpant::factory()->create();
    $this->http->fail('/documents/import');

    $this->artisan('elephpants:sync-search')
        ->expectsOutputToContain('Sync failed')
        ->assertFailed();
});

test('sync sends the public collectors along and finishes the transaction with the last batch', function (): void {
    Elephpant::factory()->create(['id' => 3]);
    $public = App\User::factory()->create(['username' => 'public-one']);
    App\User::factory()->create(['username' => 'private-one'])->forceFill(['is_public' => false])->save();
    $this->http->respond('/documents/import', []);

    $this->artisan('elephpants:sync-search')
        ->expectsOutputToContain('Synced 1 elePHPants and 1 collectors')
        ->assertSuccessful();

    expect($this->http->requests)->toHaveCount(1)
        ->and($this->http->requests[0]['url'])->toContain('transactionId=full-sync-')->toContain('transactionCompleted=1')
        ->and($this->http->requests[0]['data'])
        ->toContain('"ELEPHPANT-3"')
        ->toContain('"COLLECTOR-'.$public->id.'"')
        ->toContain('public-one')
        ->not->toContain('private-one');
});
