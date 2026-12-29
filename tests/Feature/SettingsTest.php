<?php

declare(strict_types=1);

use App\User;

test('guests are redirected to login from the settings page', function (): void {
    $this->get(route('settings.index'))->assertRedirect(route('login'));
});

test('settings page offers the light, dark and system themes', function (): void {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('settings.index'));

    $response->assertOk()
        ->assertSee('x-model="$flux.appearance"', false)
        ->assertSeeInOrder(['value="light"', 'Light', 'value="dark"', 'Dark', 'value="system"', 'System'], false);
});

test('the account menu and the mobile sidebar link to the settings page', function (): void {
    $user = User::factory()->create();

    $content = $this->actingAs($user)->get(route('home'))->assertOk()->getContent();

    expect(substr_count((string) $content, 'href="'.route('settings.index').'"'))->toBe(2);
});

test('guests do not see a link to the settings page', function (): void {
    $this->get(route('home'))->assertOk()->assertDontSee(route('settings.index'));
});
