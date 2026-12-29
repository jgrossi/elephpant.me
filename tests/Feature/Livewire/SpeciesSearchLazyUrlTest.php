<?php

declare(strict_types=1);

use App\Elephpant;

/**
 * The catalogue is loaded lazily: the search term only reaches the component through the Referer of that second
 * request, the request itself carries no query string.
 */
test('species page keeps the q of the url when the catalogue is loaded lazily', function (): void {
    Elephpant::factory()->create(['name' => 'Alpha Elephant']);
    Elephpant::factory()->create(['name' => 'Beta Elephant']);

    $url = route('elephpants.index', ['q' => 'Alpha']);
    $page = $this->get($url)->assertSuccessful()->getContent();

    expect(preg_match('/wire:snapshot="([^"]+)"[^>]*wire:name="species-search"[^>]*__lazyLoad\(&#039;([^&]+)&#039;\)/s', $page, $matches))->toBe(1);

    $response = $this->withHeaders(['Referer' => $url, 'X-Livewire' => 'true'])
        ->postJson(app('livewire')->getUpdateUri(), [
            '_token'     => csrf_token(),
            'components' => [[
                'snapshot' => html_entity_decode($matches[1]),
                'updates'  => [],
                'calls'    => [['path' => '', 'method' => '__lazyLoad', 'params' => [$matches[2]]]],
            ]],
        ])
        ->assertSuccessful();

    $html = $response->json('components.0.effects.html');

    expect($html)->toContain('Alpha Elephant')->not->toContain('Beta Elephant');
});
