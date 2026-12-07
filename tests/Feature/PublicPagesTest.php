<?php

declare(strict_types=1);

use App\Models\Server;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Server::factory()->create(['is_active' => true]);
});

test('the calendar page renders its component with its own translations', function () {
    $response = $this->get(route('calendar', ['game' => 'evo']));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('calendar'));

    expect($response->inertiaProps()['pageTranslations']['cal.title'])->toBe('Weekly calendar');
});

test('the proposals page renders its component with its own translations', function () {
    $response = $this->get(route('proposals', ['game' => 'evo']));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('proposals'));

    expect($response->inertiaProps()['pageTranslations']['props.title'])->toBe('Proposals');
});

test('every public page shares the ui group', function (string $path) {
    $props = $this->get($path)->inertiaProps();

    expect($props['translations'])->toHaveKeys(['ui.theme', 'ui.lang', 'ui.tz', 'nav.home']);
})->with(['/', '/evo/calendar', '/evo/proposals']);

test('guests share a null user', function () {
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('auth.user', null));
});

test('a signed in user shares only its id and name', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/')->assertInertia(
        fn (Assert $page) => $page->where('auth.user', ['id' => $user->id, 'name' => $user->name, 'is_admin' => false]),
    );
});

test('responses do not set the retired appearance cookie', function (string $path) {
    $this->get($path)->assertCookieMissing('appearance');
})->with(['/', '/evo/calendar', '/evo/proposals']);

test('the page shell applies the stored theme before the first paint', function () {
    $html = $this->get('/')->getContent();

    expect($html)->toContain("localStorage.getItem('sg-theme')")
        ->toContain('prefers-color-scheme: light')
        ->not->toContain('class="dark"');
});
