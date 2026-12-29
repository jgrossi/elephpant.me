<?php

declare(strict_types=1);

use App\Elephpant;
use App\Format;
use App\Search\DatabaseElephpantSearch;
use App\Search\ElephpantSearch;

test('the database driver is the default', function (): void {
    expect(app(ElephpantSearch::class))->toBeInstanceOf(DatabaseElephpantSearch::class);
});

test('search matches name, description, sponsor and year, newest first', function (): void {
    $byName = Elephpant::factory()->create(['name' => 'Needle', 'year' => 2010]);
    $byDescription = Elephpant::factory()->create(['description' => 'Has a needle', 'year' => 2012]);
    $bySponsor = Elephpant::factory()->create(['sponsor' => 'Needle Inc', 'year' => 2014]);
    Elephpant::factory()->create(['name' => 'Other', 'description' => 'Other', 'sponsor' => 'Other', 'year' => 2016]);

    $search = app(DatabaseElephpantSearch::class);

    expect($search->search('needle')->ids)->toBe([$bySponsor->id, $byDescription->id, $byName->id])
        ->and($search->search('2016')->ids)->toHaveCount(1)
        ->and($search->search('')->ids)->toHaveCount(4);
});

test('search applies filters and counts every option as if its own filter was not set', function (): void {
    $blue2020 = Elephpant::factory()->create(['year' => 2020, 'color' => 'Blue', 'format' => Format::Small]);
    Elephpant::factory()->create(['year' => 2020, 'color' => 'Pink', 'format' => Format::Large]);
    Elephpant::factory()->create(['year' => 2021, 'color' => 'Blue', 'format' => Format::Small]);

    $result = app(DatabaseElephpantSearch::class)->search('', ['years' => ['2020'], 'colors' => ['Blue']]);

    expect($result->ids)->toBe([$blue2020->id])
        ->and($result->facets)->toBe([
            'years'  => ['2021' => 1, '2020' => 1],
            'colors' => ['Pink' => 1, 'Blue' => 1],
            'sizes'  => ['small' => 1],
        ]);
});

test('suggest completes names and skips the typed query', function (): void {
    Elephpant::factory()->create(['name' => 'Sylius']);
    Elephpant::factory()->create(['name' => 'Sylius Pink']);
    Elephpant::factory()->create(['name' => '<b>Sylius</b>']);
    Elephpant::factory()->create(['name' => 'Other']);

    $search = app(DatabaseElephpantSearch::class);

    expect($search->suggest('sylius'))->toBe([
        ['value' => '<b>Sylius</b>', 'highlighted' => '&lt;b&gt;Sylius&lt;/b&gt;'],
        ['value' => 'Sylius Pink', 'highlighted' => 'Sylius Pink'],
    ])->and($search->suggest(' '))->toBe([])
        ->and($search->similarQueries('sylius'))->toBe([]);
});

test('search ignores the letter case of filter values', function (): void {
    $blueSmall = Elephpant::factory()->create(['year' => 2020, 'color' => 'Blue', 'format' => Format::Small]);
    Elephpant::factory()->create(['year' => 2020, 'color' => 'Pink', 'format' => Format::Small]);

    $result = app(DatabaseElephpantSearch::class)->search('', ['colors' => ['blue'], 'sizes' => ['SMALL']]);

    expect($result->ids)->toBe([$blueSmall->id])
        ->and($result->facets['colors'])->toBe(['Pink' => 1, 'Blue' => 1]);
});
