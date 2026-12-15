<?php

declare(strict_types=1);

use App\Actions\Servers\IngestServerLogs;
use App\Actions\Servers\ResolveObservedCar;
use App\Enums\WeekStatus;
use App\Integration\Server\Log\SessionType;
use App\Integration\Server\ServerDriver;
use App\Integration\Server\ServerDriverManager;
use App\Jobs\SendWelcomeMessage;
use App\Models\BestLap;
use App\Models\Car;
use App\Models\Driver;
use App\Models\Lap;
use App\Models\RaceResult;
use App\Models\Server;
use App\Models\Track;
use App\Models\Week;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/ScriptedEventDriver.php';

function observedLog(): array
{
    return file(__DIR__.'/../../Fixtures/logs/synthetic/observer-laps.log', FILE_IGNORE_NEW_LINES);
}

function ingestObserved(Server $server, array $lines): void
{
    ScriptedEventDriver::$lines = $lines;

    app(IngestServerLogs::class)->handle($server);
}

function porsche(string $variant, string $runtimeName = 'ks_porsche_964_turbo_3_6'): Car
{
    return Car::factory()->create([
        'display_name' => "Porsche 911 Turbo 3.6 (964) - {$variant}",
        'brand' => 'Porsche',
        'runtime_name' => $runtimeName,
    ]);
}

beforeEach(function () {
    config(['mvp.chat_bot' => ['steam_id' => '76561198000000099', 'name' => 'Admin']]);
    $this->travelTo(CarbonImmutable::parse('2026-12-15 19:36:00', 'UTC'));
    Queue::fake();
    ScriptedEventDriver::reset();
    app()->instance(ServerDriverManager::class, new class extends ServerDriverManager
    {
        public function __construct() {}

        public function for(Server $server): ServerDriver
        {
            return new ScriptedEventDriver;
        }
    });

    $this->server = Server::factory()->create(['is_active' => true]);
    $this->standard = porsche('Standard');
    $this->x88 = porsche('X88');
    $this->track = Track::factory()->practice()->create();
    $this->week = Week::factory()->for($this->server)->status(WeekStatus::Active)->create(['track_id' => Track::factory()->pairedWith($this->track)->create()->id]);
    $this->week->cars()->attach($this->x88->id);
});

test('the observer gives each lap its car and validity, wherever the page is cut', function (int $cut) {
    ingestObserved($this->server, array_slice(observedLog(), 0, $cut));
    ingestObserved($this->server, observedLog());

    expect(Lap::query()->orderBy('recorded_at')->get()->map->only(['lap_ms', 'car_id', 'is_valid'])->all())->toBe([
        ['lap_ms' => 113034, 'car_id' => $this->x88->id, 'is_valid' => true],
        ['lap_ms' => 124860, 'car_id' => $this->x88->id, 'is_valid' => false],
    ])
        ->and(BestLap::query()->sole()->only(['track_id', 'car_id', 'lap_ms']))->toBe(['track_id' => $this->track->id, 'car_id' => $this->x88->id, 'lap_ms' => 113034]);
})->with(['single page' => 9, 'before the valid lap event' => 6, 'before the invalid lap event' => 8]);

test('a stored lap found invalid later gives the best lap back to the previous one', function () {
    $driver = Driver::factory()->create(['steam_id' => '76561198000000001']);
    $previous = Lap::factory()->create(['server_id' => $this->server->id, 'driver_id' => $driver->id, 'car_id' => $this->x88->id, 'track_id' => $this->week->track_id, 'lap_ms' => 115000]);
    $lines = array_slice(observedLog(), 0, 7);
    $lines[6] = str_replace('"valid":true', '"valid":false', $lines[6]);

    ingestObserved($this->server, array_slice($lines, 0, 6));
    expect(BestLap::query()->sole()->lap_ms)->toBe(113034);

    ingestObserved($this->server, $lines);
    expect(BestLap::query()->sole()->only(['lap_id', 'lap_ms']))->toBe(['lap_id' => $previous->id, 'lap_ms' => 115000]);
});

test('a lap corrected after the race has finished updates its results', function () {
    $lines = observedLog();
    $race = [
        '[2026-12-15 19:37:00.000] [gameplay] [info] InstantRaceRemote Race created',
        ...array_slice($lines, 0, 5),
        $lines[7],
        '[2026-12-15 19:39:43.900] [gameplay] [info] [SERVER] setSessionPhase Ended',
    ];

    ingestObserved($this->server, $race);
    expect(RaceResult::query()->sole()->best_lap_ms)->toBe(124860)
        ->and(Lap::query()->sole()->session->type)->toBe(SessionType::Race);

    ingestObserved($this->server, [...$race, $lines[8]]);
    expect(RaceResult::query()->sole()->best_lap_ms)->toBeNull();
});

test('going out on track queues one welcome with the car of the catalog', function () {
    foreach ([4, 5, 9] as $length) {
        ingestObserved($this->server, array_slice(observedLog(), 0, $length));
    }

    Queue::assertPushedTimes(SendWelcomeMessage::class, 1);
    Queue::assertPushed(fn (SendWelcomeMessage $job): bool => $job->steamId === '76561198000000001' && $job->carRuntimeName === 'ks_porsche_964_turbo_3_6');
});

test('a car missing from the catalog still gets a welcome and leaves the lap without car', function () {
    Week::query()->firstOrFail()->cars()->detach();
    Car::query()->delete();

    ingestObserved($this->server, observedLog());

    Queue::assertPushed(fn (SendWelcomeMessage $job): bool => $job->carRuntimeName === null);
    expect(Lap::query()->whereNull('car_id')->count())->toBe(2)->and(BestLap::query()->count())->toBe(0);
});

test('the observed car prefers the week and then the lowest id', function () {
    $resolve = fn (?Week $week, string $model, ?string $brand = 'Porsche'): ?int => app(ResolveObservedCar::class)->handle($week, $model, $brand)?->id;
    $name = 'Porsche 911 Turbo 3.6 (964)';

    expect($resolve($this->week, $name))->toBe($this->x88->id)
        ->and($resolve(null, $name))->toBe($this->standard->id)
        ->and($resolve($this->week, $name, 'Ferrari'))->toBeNull()
        ->and($resolve($this->week, 'Porsche 911 Turbo'))->toBeNull();

    $this->week->cars()->attach($this->standard->id);

    expect($resolve($this->week->fresh(), $name))->toBe($this->standard->id);
});
