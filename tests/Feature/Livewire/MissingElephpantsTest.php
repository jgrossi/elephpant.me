<?php

declare(strict_types=1);

use App\Elephpant;
use App\Livewire\MissingElephpants;
use App\User;
use Livewire\Livewire;

function missingElephpantsScenario(): array
{
    $mine = Elephpant::factory()->create(['name' => 'Owned Double', 'year' => 2010]);
    $popular = Elephpant::factory()->create(['name' => 'Popular Missing', 'year' => 2011]);
    $rare = Elephpant::factory()->create(['name' => 'Rare Missing', 'year' => 2020]);
    $nobody = Elephpant::factory()->create(['name' => 'Nobody Missing', 'year' => 2024]);

    $me = User::factory()->create();
    $me->elephpants()->attach($mine->id, ['quantity' => 2]);

    foreach ([[$popular->id], [$popular->id, $rare->id]] as $doubles) {
        $giver = User::factory()->create();

        foreach ($doubles as $elephpantId) {
            $giver->elephpants()->attach($elephpantId, ['quantity' => 2]);
        }
    }

    $hasMine = User::factory()->create();
    $hasMine->elephpants()->attach($rare->id, ['quantity' => 2]);
    $hasMine->elephpants()->attach($mine->id, ['quantity' => 1]);

    return compact('me', 'mine', 'popular', 'rare', 'nobody', 'hasMine');
}

test('profile page shows the missing elephpants slider', function (): void {
    $scenario = missingElephpantsScenario();

    $this->actingAs($scenario['me'])
        ->get(route('profile.edit'))
        ->assertSuccessful()
        ->assertSeeLivewire(MissingElephpants::class);
});

test('missing elephpants lists what the user does not own, easiest to trade first', function (): void {
    $scenario = missingElephpantsScenario();
    $this->actingAs($scenario['me']);

    $component = Livewire::withoutLazyLoading()->test(MissingElephpants::class);

    expect($component->instance()->slides->pluck('name')->all())->toBe(['Popular Missing', 'Rare Missing', 'Nobody Missing'])
        ->and($component->instance()->givers)->toBe([$scenario['popular']->id => 2, $scenario['rare']->id => 1]);

    $component->assertSee("ElePHPants you don't have yet", false)
        ->assertSee('3 still missing in your herd.')
        ->assertSee('2 traders')
        ->assertSee('1 trader')
        ->assertSee('No double yet')
        ->assertDontSee('Owned Double')
        ->assertSeeHtml('href="'.route('trades.senders', ['elephpantId' => $scenario['popular']->id]).'"');
});

test('missing elephpants counts everybody with a double for a user without doubles', function (): void {
    $scenario = missingElephpantsScenario();
    $newcomer = User::factory()->create();
    $this->actingAs($newcomer);

    $component = Livewire::withoutLazyLoading()->test(MissingElephpants::class);

    expect($component->instance()->givers)->toBe([
        $scenario['mine']->id    => 1,
        $scenario['popular']->id => 2,
        $scenario['rare']->id    => 2,
    ]);

    $component->assertSee('2 with a double')->assertDontSee('2 traders');
});

test('missing elephpants shows nothing to a complete herd', function (): void {
    $user = User::factory()->create();
    $user->elephpants()->attach(Elephpant::factory()->create()->id, ['quantity' => 1]);
    $this->actingAs($user);

    Livewire::withoutLazyLoading()->test(MissingElephpants::class)
        ->assertDontSee("ElePHPants you don't have yet", false);
});

test('missing elephpants shows at most twenty slides', function (): void {
    Elephpant::factory()->count(25)->create();
    $this->actingAs(User::factory()->create());

    $component = Livewire::withoutLazyLoading()->test(MissingElephpants::class);

    expect($component->instance()->slides)->toHaveCount(20);
    $component->assertSee('25 still missing in your herd.');
});

test('my herd page shows the missing elephpants slider', function (): void {
    $scenario = missingElephpantsScenario();

    $this->actingAs($scenario['me'])
        ->get(route('herds.edit'))
        ->assertSuccessful()
        ->assertSeeLivewire(MissingElephpants::class);
});

test('missing elephpants slider drops an elephpant once the herd editor reports it as added', function (): void {
    $scenario = missingElephpantsScenario();
    $this->actingAs($scenario['me']);

    $component = Livewire::withoutLazyLoading()->test(MissingElephpants::class)
        ->assertSee('Popular Missing');

    $scenario['me']->elephpants()->attach($scenario['popular']->id, ['quantity' => 1]);

    $component->dispatch('refreshStats', stats: [])
        ->assertDontSee('Popular Missing')
        ->assertSee('Rare Missing')
        ->assertSee('2 still missing in your herd.');
});
