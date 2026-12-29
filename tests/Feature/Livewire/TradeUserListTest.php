<?php

declare(strict_types=1);

use App\Livewire\TradeUserList;
use App\User;
use Livewire\Livewire;

test('trade user list renders with no users', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $component = Livewire::test(TradeUserList::class, ['country' => null, 'countries' => []]);

    $component->assertStatus(200);
});

test('trade user list accepts country and countries', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $component = Livewire::test(TradeUserList::class, [
        'country'   => 'GBR',
        'countries' => ['GBR' => ['name' => 'United Kingdom', 'flag' => '🇬🇧']],
    ]);

    $component->assertSet('country', 'GBR');
    $component->assertSet('countries', ['GBR' => ['name' => 'United Kingdom', 'flag' => '🇬🇧']]);
});


test('trade user list uses simple pagination', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    $elephpant = \App\Elephpant::factory()->create();
    $user->elephpants()->attach($elephpant->id, ['quantity' => 2]);
    $component = Livewire::test(TradeUserList::class);
    expect($component->get('users'))->toBeInstanceOf(\Illuminate\Pagination\Paginator::class);
});

function tradeSearchScenario(): array
{
    $me = User::factory()->create();
    $mine = \App\Elephpant::factory()->create(['name' => 'My Double']);
    $phackyderm = \App\Elephpant::factory()->create(['name' => 'pHackyderm']);
    $other = \App\Elephpant::factory()->create(['name' => 'Something Else']);
    $me->elephpants()->attach($mine->id, ['quantity' => 2]);

    $withPhackyderm = User::factory()->create(['name' => 'Alice Example', 'username' => 'alice']);
    $withPhackyderm->elephpants()->attach($phackyderm->id, ['quantity' => 2]);

    $withOther = User::factory()->create(['name' => 'Bob Builder', 'username' => 'bobby']);
    $withOther->elephpants()->attach($other->id, ['quantity' => 2]);

    $singleOnly = User::factory()->create(['name' => 'Carol Single', 'username' => 'carol']);
    $singleOnly->elephpants()->attach($phackyderm->id, ['quantity' => 1]);
    $singleOnly->elephpants()->attach($other->id, ['quantity' => 2]);

    return compact('me', 'phackyderm', 'other', 'withPhackyderm', 'withOther', 'singleOnly');
}

test('trade user list finds the traders with a double of the searched elephpant', function (): void {
    $scenario = tradeSearchScenario();
    $this->actingAs($scenario['me']);

    $component = Livewire::test(TradeUserList::class)->set('q', 'phacky');

    expect($component->get('users')->pluck('username')->all())->toBe(['alice'])
        ->and($component->get('userCount'))->toBe(1)
        ->and($component->get('matchingElephpantIds'))->toBe([$scenario['phackyderm']->id]);

    $component->assertSee('Alice Example')
        ->assertDontSee('Bob Builder')
        ->assertDontSee('Carol Single')
        ->assertSeeHtml('data-search-match');
});

test('trade user list finds traders by name and username', function (): void {
    $scenario = tradeSearchScenario();
    $this->actingAs($scenario['me']);

    expect(Livewire::test(TradeUserList::class)->set('q', 'builder')->get('users')->pluck('username')->all())->toBe(['bobby'])
        ->and(Livewire::test(TradeUserList::class)->set('q', 'caro')->get('users')->pluck('username')->all())->toBe(['carol']);
});

test('trade user list ignores a search for an elephpant the user already owns', function (): void {
    $scenario = tradeSearchScenario();
    $scenario['me']->elephpants()->attach($scenario['phackyderm']->id, ['quantity' => 1]);
    $this->actingAs($scenario['me']);

    Livewire::test(TradeUserList::class)
        ->set('q', 'phackyderm')
        ->assertSee('No traders match your search.')
        ->assertSee('Nobody you can trade with has that name')
        ->assertSeeHtml('wire:click="clearSearch"')
        ->call('clearSearch')
        ->assertSet('q', '')
        ->assertDontSee('No traders match your search.');
});

test('trade user list searches from two characters on and combines with the country', function (): void {
    $scenario = tradeSearchScenario();
    $scenario['withPhackyderm']->update(['country_code' => 'GBR']);
    $scenario['withOther']->update(['country_code' => 'DEU']);
    $this->actingAs($scenario['me']);

    $component = Livewire::test(TradeUserList::class)->set('q', 'p');

    expect($component->get('users'))->toHaveCount(3);

    $component->set('q', 'example')->set('country', 'DEU');

    expect($component->get('users'))->toHaveCount(0);

    $component->set('country', 'GBR');

    expect($component->get('users')->pluck('username')->all())->toBe(['alice']);
});

test('trade user list search returns to the first page', function (): void {
    $scenario = tradeSearchScenario();
    $this->actingAs($scenario['me']);

    Livewire::test(TradeUserList::class)
        ->call('setPage', 2)
        ->set('q', 'alice')
        ->assertSet('paginators.page', 1);
});

test('trade user list also finds the traders the search service matched by name', function (): void {
    $scenario = tradeSearchScenario();
    $this->actingAs($scenario['me']);
    $bobId = $scenario['withOther']->id;

    $this->app->bind(App\Search\CollectorSearch::class, fn () => new class($bobId) implements App\Search\CollectorSearch {
        public function __construct(private int $userId)
        {
        }

        public function search(string $query, int $limit = 20): array
        {
            return [$this->userId];
        }

        public function countByCountry(): array
        {
            return [];
        }

        public function countTradersByCountry(array $wantedElephpantIds, array $spareElephpantIds): array
        {
            return [];
        }

        public function findTraders(array $wantedElephpantIds, array $spareElephpantIds, int $limit = 20): array
        {
            return [];
        }

        public function countGiversByElephpant(array $wantedElephpantIds, array $spareElephpantIds): array
        {
            return [];
        }
    });

    expect(Livewire::test(TradeUserList::class)->set('q', 'bulider')->get('users')->pluck('username')->all())->toBe(['bobby']);
});

test('trade area shows the number of traders per country in the country filter', function (): void {
    $scenario = tradeSearchScenario();
    $scenario['withPhackyderm']->update(['country_code' => 'GBR']);
    $scenario['withOther']->update(['country_code' => 'GBR']);
    $scenario['singleOnly']->update(['country_code' => 'BRA']);
    $this->actingAs($scenario['me']);

    expect(app(App\Queries\TradingUsersQuery::class)->countTradersByCountry($scenario['me']))->toEqualCanonicalizing(['GBR' => 2, 'BRA' => 1])
        ->and(app(App\Queries\TradingUsersQuery::class)->getCountryCodesWithTraders($scenario['me']))->toEqualCanonicalizing(['GBR', 'BRA']);

    $names = App\Country::forDropdown(['GBR', 'BRA', 'CAN']);

    $this->get(route('trades.index', ['country' => 'CAN']))
        ->assertSuccessful()
        ->assertSee($names['GBR']['name'].' (2)')
        ->assertSee($names['BRA']['name'].' (1)')
        ->assertSee($names['CAN']['name'].' (0)');

    $this->get(route('trades.senders', ['elephpantId' => $scenario['phackyderm']->id]))
        ->assertSuccessful()
        ->assertSee($names['GBR']['name'].' (1)')
        ->assertDontSee($names['BRA']['name'].' (');
});

test('trade user list narrows the trader numbers of the country filter to the search', function (): void {
    $scenario = tradeSearchScenario();
    $scenario['withPhackyderm']->update(['country_code' => 'GBR']);
    $scenario['withOther']->update(['country_code' => 'GBR']);
    $scenario['singleOnly']->update(['country_code' => 'BRA']);
    $this->actingAs($scenario['me']);

    $countries = [
        'GBR' => ['name' => 'United Kingdom', 'flag' => '', 'traders' => 2],
        'BRA' => ['name' => 'Brazil', 'flag' => '', 'traders' => 1],
    ];

    $component = Livewire::test(TradeUserList::class, ['countries' => $countries])
        ->assertSee('United Kingdom (2)')
        ->assertSee('Brazil (1)')
        ->set('q', 'phacky')
        ->assertSee('United Kingdom (1)')
        ->assertSee('Brazil (0)')
        ->set('country', 'GBR');

    expect($component->get('users'))->toHaveCount(1)
        ->and($component->get('countryOptions')['GBR']['traders'])->toBe(1);

    $component->set('q', '')->assertSee('United Kingdom (2)');
});
