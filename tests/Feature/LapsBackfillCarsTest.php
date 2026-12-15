<?php

declare(strict_types=1);

use App\Models\BestLap;
use App\Models\Car;
use App\Models\Lap;
use App\Models\Server;
use App\Models\Track;
use App\Models\Week;
use Carbon\CarbonImmutable;

/**
 * @param  array<int, Car>  $cars
 */
function backfillWeek(Server $server, array $cars, string $at = '2026-12-14 12:00:00'): Week
{
    $week = Week::factory()->startingAt(CarbonImmutable::parse($at))->create(['server_id' => $server->id, 'track_id' => Track::factory()->create()->id]);
    $week->cars()->attach(collect($cars)->pluck('id'));

    return $week;
}

function carlessLap(Server $server, Week $week, string $at = '2026-12-14 12:00:00'): Lap
{
    return Lap::factory()->create([
        'server_id' => $server->id,
        'car_id' => null,
        'track_id' => $week->track_id,
        'lap_ms' => 90000,
        'is_valid' => true,
        'recorded_at' => CarbonImmutable::parse($at),
    ]);
}

test('a week with one model and several variants assigns the lowest car id', function () {
    $server = Server::factory()->create();
    $standard = Car::factory()->create(['display_name' => 'Porsche 911 - Standard', 'brand' => 'Porsche']);
    $x88 = Car::factory()->create(['display_name' => 'Porsche 911 - X88', 'brand' => 'Porsche']);
    $week = backfillWeek($server, [$x88, $standard]);
    $lap = carlessLap($server, $week);

    $this->artisan('laps:backfill-cars', ['--apply' => true])
        ->expectsOutputToContain('1 laps to assign')
        ->assertSuccessful();

    expect($lap->fresh()->car_id)->toBe($standard->id)
        ->and(BestLap::query()->where('lap_id', $lap->id)->exists())->toBeTrue();
});

test('a week with several models leaves the lap untouched', function () {
    $server = Server::factory()->create();
    $week = backfillWeek($server, [
        Car::factory()->create(['display_name' => 'Ferrari 296 GT3 - Standard', 'brand' => 'Ferrari']),
        Car::factory()->create(['display_name' => 'BMW M4 GT3 - Standard', 'brand' => 'BMW']),
    ]);
    $lap = carlessLap($server, $week);

    $this->artisan('laps:backfill-cars', ['--apply' => true])
        ->expectsOutputToContain('several models')
        ->assertSuccessful();

    expect($lap->fresh()->car_id)->toBeNull()
        ->and(BestLap::query()->count())->toBe(0);
});

test('a lap outside any week is left untouched', function () {
    $server = Server::factory()->create();
    $week = backfillWeek($server, [Car::factory()->create(['display_name' => 'Porsche 911 - Standard', 'brand' => 'Porsche'])]);
    $lap = carlessLap($server, $week, '2026-10-01 12:00:00');

    $this->artisan('laps:backfill-cars', ['--apply' => true])
        ->expectsOutputToContain('no week')
        ->assertSuccessful();

    expect($lap->fresh()->car_id)->toBeNull();
});

test('without --apply nothing is written', function () {
    $server = Server::factory()->create();
    $week = backfillWeek($server, [Car::factory()->create(['display_name' => 'Porsche 911 - Standard', 'brand' => 'Porsche'])]);
    $lap = carlessLap($server, $week);

    $this->artisan('laps:backfill-cars')
        ->expectsOutputToContain('1 laps to assign')
        ->expectsOutputToContain('Simulation only')
        ->assertSuccessful();

    expect($lap->fresh()->car_id)->toBeNull()
        ->and(BestLap::query()->count())->toBe(0);
});
