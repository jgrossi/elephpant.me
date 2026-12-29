<?php

declare(strict_types=1);

use App\Livewire\RankingTable;
use Livewire\Livewire;

test('ranking table renders', function (): void {
    $component = Livewire::test(RankingTable::class);

    $component->assertStatus(200);
});

test('ranking table selectCountry sets country', function (): void {
    $component = Livewire::test(RankingTable::class)
        ->call('selectCountry', 'GBR');

    $component->assertSet('country', 'GBR');
});


test('ranking table shows double elephpant count between unique and total', function (): void {
    $user = \App\User::factory()->create(['country_code' => 'GBR']);
    $first = \App\Elephpant::factory()->create();
    $second = \App\Elephpant::factory()->create();
    $user->elephpants()->attach($first->id, ['quantity' => 2]);
    $user->elephpants()->attach($second->id, ['quantity' => 1]);
    Livewire::test(RankingTable::class)->assertSeeInOrder(['Unique', 'Double', 'Total'])->assertSeeInOrder(['2', '1', '3']);
});

test('ranking table offers the countries with their number of collectors', function (): void {
    $elephpant = \App\Elephpant::factory()->create();

    foreach (['GBR', 'GBR', 'BRA'] as $country) {
        \App\User::factory()->create(['country_code' => $country])->elephpants()->attach($elephpant->id, ['quantity' => 1]);
    }

    \App\User::factory()->create(['country_code' => 'USA']);

    $countries = Livewire::test(RankingTable::class)->instance()->countries;

    expect(array_keys($countries))->toEqualCanonicalizing(['GBR', 'BRA'])
        ->and($countries['GBR']['collectors'])->toBe(2)
        ->and($countries['BRA']['collectors'])->toBe(1);

    Livewire::test(RankingTable::class)->assertSee($countries['GBR']['name'].' (2)');
});
