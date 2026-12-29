<?php

declare(strict_types=1);

use App\Elephpant;
use App\Livewire\SearchOverlay;
use Livewire\Livewire;

test('search overlay is part of every page', function (): void {
    $this->get(route('rankings.index'))
        ->assertSuccessful()
        ->assertSeeLivewire(SearchOverlay::class);
});

test('search overlay asks for two characters before it searches', function (): void {
    Elephpant::factory()->create(['name' => 'Sylius Pink']);

    Livewire::test(SearchOverlay::class)
        ->assertSeeHtml('placeholder="Search for ElePHPants"')
        ->set('q', 's')
        ->assertDontSee('Sylius Pink')
        ->assertDontSee('Nothing matches your search.')
        ->set('q', 'sy')
        ->assertSee('Sylius Pink');
});

test('search overlay lists the best matches with a link to the catalogue', function (): void {
    Elephpant::factory()->create(['name' => 'Sylius Pink', 'sponsor' => 'Sylius', 'year' => 2019]);
    Elephpant::factory()->create(['name' => 'Other']);
    Elephpant::factory()->count(7)->create(['name' => 'Sylius Clone', 'year' => 2010]);

    $component = Livewire::test(SearchOverlay::class)->set('q', 'sylius');

    expect($component->instance()->results)->toHaveCount(6)
        ->and($component->instance()->results->first()->name)->toBe('Sylius Pink');

    $component->assertSee('Sylius Pink')
        ->assertSee('Showing 6 of 8')
        ->assertDontSee('Other')
        ->assertSeeHtml('href="'.e(route('elephpants.index', ['q' => 'Sylius Pink'])).'"');
});

test('search overlay offers clickable suggestions', function (): void {
    Elephpant::factory()->create(['name' => "Rock'n Roll"]);

    Livewire::test(SearchOverlay::class)
        ->set('q', 'rock')
        ->assertSee('Suggestions:')
        ->assertSeeHtml('wire:click="applySuggestion('.Illuminate\Support\Js::from("Rock'n Roll")->toHtml().')"')
        ->call('applySuggestion', "Rock'n Roll")
        ->assertSet('q', "Rock'n Roll");
});

test('search overlay tells when nothing matches', function (): void {
    Livewire::test(SearchOverlay::class)
        ->set('q', 'nothing')
        ->assertSee('Nothing matches your search.');
});

test('search overlay sends the visitor to the catalogue with the query', function (): void {
    Livewire::test(SearchOverlay::class)
        ->set('q', ' sylius ')
        ->call('showAllResults')
        ->assertRedirect(route('elephpants.index', ['q' => 'sylius']));

    Livewire::test(SearchOverlay::class)
        ->call('showAllResults')
        ->assertNoRedirect();
});

test('search credits batteryincluded only while it answers the search', function (): void {
    Livewire::test(SearchOverlay::class)->assertDontSee('Search powered by');
    Livewire::withoutLazyLoading()->test(App\Livewire\SpeciesSearch::class, ['mode' => 'catalog'])->assertDontSee('Search powered by');

    config(['batteryincluded.driver' => 'batteryincluded']);
    $this->app->instance(BatteryIncludedSdk\Client\HttpClientInterface::class, new Tests\Feature\Search\FakeHttpClient());

    Livewire::test(SearchOverlay::class)
        ->assertSee('Search powered by')
        ->assertSeeHtml('img/batteryincluded-logo.webp');
    Livewire::withoutLazyLoading()->test(App\Livewire\SpeciesSearch::class, ['mode' => 'catalog'])->assertSee('Search powered by');
});

test('search overlay lists collectors with a public herd by name and username', function (): void {
    App\User::factory()->create(['name' => 'Thomas Example', 'username' => 'teiling88']);
    App\User::factory()->create(['name' => 'Private Thomas', 'username' => 'hidden'])->forceFill(['is_public' => false])->save();
    App\User::factory()->create(['name' => 'Somebody Else', 'username' => 'else']);

    Livewire::test(SearchOverlay::class)
        ->set('q', 'teiling')
        ->assertSee('Collectors')
        ->assertSee('Thomas Example')
        ->assertSee('@teiling88')
        ->assertSeeHtml('href="'.route('herds.show', ['username' => 'teiling88']).'"')
        ->assertDontSee('Nothing matches your search.')
        ->set('q', 'thomas')
        ->assertSee('Thomas Example')
        ->assertDontSee('Private Thomas')
        ->assertDontSee('Somebody Else');
});

test('search overlay hides a collector the search index still lists after the herd became private', function (): void {
    $user = App\User::factory()->create(['name' => 'Now Private']);
    $user->forceFill(['is_public' => false])->save();

    $this->app->bind(App\Search\CollectorSearch::class, fn () => new class($user->id) implements App\Search\CollectorSearch {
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

    Livewire::test(SearchOverlay::class)
        ->set('q', 'private')
        ->assertDontSee('Now Private')
        ->assertSee('Nothing matches your search.');
});

function overlayTradeScenario(): array
{
    $mine = Elephpant::factory()->create(['name' => 'My Double']);
    $partner = Elephpant::factory()->create(['name' => 'PHPartner']);

    $me = App\User::factory()->create();
    $me->elephpants()->attach($mine->id, ['quantity' => 2]);

    $giver = App\User::factory()->create(['name' => 'Gina Giver', 'username' => 'gina']);
    $giver->elephpants()->attach($partner->id, ['quantity' => 2]);

    $singleOwner = App\User::factory()->create(['name' => 'Sam Single']);
    $singleOwner->elephpants()->attach($partner->id, ['quantity' => 1]);

    $hasMine = App\User::factory()->create(['name' => 'Harry Hasmine']);
    $hasMine->elephpants()->attach($partner->id, ['quantity' => 2]);
    $hasMine->elephpants()->attach($mine->id, ['quantity' => 1]);

    $private = App\User::factory()->create(['name' => 'Petra Private']);
    $private->elephpants()->attach($partner->id, ['quantity' => 2]);
    $private->forceFill(['is_public' => false])->save();

    return compact('me', 'mine', 'partner', 'giver');
}

test('search overlay shows the signed-in user who can give the searched elephpant', function (): void {
    $scenario = overlayTradeScenario();
    $this->actingAs($scenario['me']);

    Livewire::test(SearchOverlay::class)
        ->set('q', 'phpartner')
        ->assertSee('Traders with a double for you')
        ->assertSee('Gina Giver')
        ->assertSee('Can give: PHPartner')
        ->assertSeeHtml('href="'.route('herds.show', ['username' => 'gina']).'"')
        ->assertSeeHtml('href="'.e(route('trades.index', ['q' => 'phpartner'])).'"')
        ->assertDontSee('Sam Single')
        ->assertDontSee('Harry Hasmine')
        ->assertDontSee('Petra Private');
});

test('search overlay shows no traders to guests, for owned elephpants or without doubles', function (): void {
    $scenario = overlayTradeScenario();

    Livewire::test(SearchOverlay::class)
        ->set('q', 'phpartner')
        ->assertSee('PHPartner')
        ->assertDontSee('Traders with a double for you');

    $this->actingAs($scenario['giver']);

    Livewire::test(SearchOverlay::class)
        ->set('q', 'phpartner')
        ->assertDontSee('Traders with a double for you');

    $withoutDoubles = App\User::factory()->create();
    $this->actingAs($withoutDoubles);

    Livewire::test(SearchOverlay::class)
        ->set('q', 'phpartner')
        ->assertDontSee('Traders with a double for you');
});

test('search overlay widens to two columns only when elephpants and people are found', function (): void {
    Elephpant::factory()->create(['name' => 'Sylius Pink']);
    App\User::factory()->create(['name' => 'Sylius Fan', 'username' => 'sylius-fan']);
    App\User::factory()->create(['name' => 'Lonely Collector', 'username' => 'lonely']);

    Livewire::test(SearchOverlay::class)
        ->set('q', 'sylius')
        ->assertSeeHtml('lg:grid-cols-2')
        ->assertSeeHtml('lg:w-[min(60rem,calc(100vw-2rem))]')
        ->set('q', 'pink')
        ->assertDontSeeHtml('lg:grid-cols-2')
        ->assertDontSeeHtml('lg:w-[min(60rem,calc(100vw-2rem))]')
        ->set('q', 'lonely')
        ->assertDontSeeHtml('lg:grid-cols-2');
});
