<?php

declare(strict_types=1);

use App\Enums\AccCarClass;
use App\Enums\WeekStatus;
use App\Models\Car;
use App\Models\Driver;
use App\Models\Server;
use App\Models\Track;
use App\Models\Week;
use App\Support\ServerSnapshot;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

function gameHomeServers(): array
{
    $now = CarbonImmutable::parse('2026-11-04 12:00:00', 'Europe/Madrid');
    test()->travelTo($now);

    $evo = Server::factory()->create(['is_active' => true]);
    $evoWeek = Week::factory()->for($evo)->startingAt($now)->status(WeekStatus::Active)->create([
        'track_id' => Track::factory()->create(['display' => 'Imola GP', 'length_m' => 4909])->id,
    ]);
    $evoWeek->cars()->attach(Car::factory()->create(['display_name' => 'Ferrari 296 GT3'])->id);

    $acc = Server::factory()->acc()->create(['is_active' => true, 'max_players' => 30]);
    Week::factory()->for($acc)->startingAt($now)->status(WeekStatus::Active)->create([
        'track_id' => Track::factory()->acc()->create(['display' => 'Monza', 'length_m' => 5793])->id,
        'category' => AccCarClass::Gt3,
    ]);

    return [$evo, $acc, $now];
}

test('each game page shows the week of its own server', function () {
    gameHomeServers();

    $this->get('/evo')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('game')
        ->where('game', 'evo')
        ->where('status.track', 'Imola GP')
        ->where('week.configuration', ['track' => 'Imola GP', 'lengthM' => 4909, 'cars' => ['Ferrari 296 GT3']])
        ->missing('status.drivers'));

    $this->get('/es/acc')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('game')
        ->where('game', 'acc')
        ->where('status.track', 'Monza')
        ->where('week.configuration', ['track' => 'Monza', 'lengthM' => 5793, 'cars' => [], 'category' => 'GT3'])
        ->has('pageTranslations', fn (Assert $translations) => $translations->has('props.group.GT3')->has('meta.acc.home.title')->etc()));
});

test('the acc status lists the live drivers and masks the ones hidden from rankings', function () {
    [, $acc, $now] = gameHomeServers();
    Driver::factory()->create(['last_name' => 'Ghost Rider', 'hidden' => true]);
    app(ServerSnapshot::class)->store($acc, true, 2, true, $now->subSeconds(3), null, [
        ['name' => 'Ghost Rider', 'car' => 'Ferrari 296 GT3', 'number' => 7, 'laps' => 4, 'last_lap_ms' => 105000, 'best_lap_ms' => 104000],
        ['name' => 'Open Driver', 'car' => 'Porsche 911 GT3 R', 'number' => null, 'laps' => 3, 'last_lap_ms' => null, 'best_lap_ms' => null],
    ]);

    $drivers = $this->getJson('/api/estado/acc')->assertOk()->json('drivers');

    expect($drivers)->toHaveCount(2)
        ->and($drivers[0])->toMatchArray(['name' => __('lb.hidden'), 'hidden' => true, 'laps' => 4, 'lastLapMs' => 105000, 'bestLapMs' => 104000])
        ->and($drivers[1])->toMatchArray(['name' => 'Open Driver', 'hidden' => false, 'number' => null]);

    $this->getJson('/api/estado/evo')->assertOk()->assertJsonMissingPath('drivers');
});

test('the acc page takes its title, description, canonical and alternates from the acc copy', function () {
    gameHomeServers();

    $html = $this->get('/es/acc')->assertOk()->getContent();
    $base = rtrim(config('app.url'), '/');

    expect($html)->toContain('<title')
        ->and($html)->toContain(__('meta.acc.home.title', [], 'es').' - '.config('app.name'))
        ->and($html)->toContain('content="'.e(__('meta.acc.home.description', [], 'es')).'"')
        ->and($html)->toContain('rel="canonical" href="'.$base.'/es/acc"')
        ->and($html)->toContain('hreflang="en" href="'.$base.'/acc"')
        ->and($html)->not->toContain('application/ld+json');
});

test('a game without an active server has no home page', function () {
    Server::factory()->acc()->create(['is_active' => false]);

    $this->get('/acc')->assertNotFound();
    $this->get('/es/acc')->assertNotFound();
});
