<?php

declare(strict_types=1);

use App\Actions\Catalog\RunCatalogSync;
use App\Actions\Catalog\SyncAccCatalog;
use App\Actions\Servers\IngestServerLogs;
use App\Actions\Stats\RebuildBestLaps;
use App\Enums\Game;
use App\Enums\ResultSource;
use App\Integration\Server\Log\SessionType;
use App\Integration\Server\ServerDriver;
use App\Integration\Server\ServerDriverManager;
use App\Models\BestLap;
use App\Models\Car;
use App\Models\Driver;
use App\Models\Lap;
use App\Models\LogCursor;
use App\Models\RaceResult;
use App\Models\Server;
use App\Models\ServerSession;
use App\Models\Track;
use App\Support\HomeStats;
use App\Support\TrackSvg;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/ScriptedEventDriver.php';
require_once __DIR__.'/AccHelpers.php';

final class AccScriptedDriverManager extends ServerDriverManager
{
    public function for(Server $server): ServerDriver
    {
        return new ScriptedEventDriver;
    }
}

/**
 * @param  array<string, mixed>  $document
 */
function accResultLine(string $fileName, array $document): string
{
    return 'ACC_RESULT '.$fileName.' '.json_encode($document);
}

/**
 * @return array<string, mixed>
 */
function accEntry(int $carId, int $carModel, string $playerId, string $first, string $last, array $timing = []): array
{
    $driver = ['firstName' => $first, 'lastName' => $last, 'shortName' => strtoupper(substr($last, 0, 3)), 'playerId' => $playerId];

    return [
        'car' => ['carId' => $carId, 'raceNumber' => $carId, 'carModel' => $carModel, 'cupCategory' => 0, 'carGroup' => 'GT3', 'teamName' => '', 'drivers' => [$driver]],
        'currentDriver' => $driver,
        'currentDriverIndex' => 0,
        'timing' => array_merge(['lastLap' => 0, 'bestLap' => 2147483647, 'totalTime' => 0, 'lapCount' => 0, 'lastSplitId' => 0], $timing),
        'missingMandatoryPitstop' => 0,
    ];
}

/**
 * @param  list<array<string, mixed>>  $entries
 * @param  list<array<string, mixed>>  $laps
 * @return array<string, mixed>
 */
function accDocument(string $type, string $track, array $entries, array $laps): array
{
    return [
        'sessionType' => $type,
        'trackName' => $track,
        'sessionIndex' => 0,
        'raceWeekendIndex' => 0,
        'serverName' => 'FastGrid ACC',
        'sessionResult' => ['bestlap' => 0, 'bestSplits' => [], 'isWetSession' => 0, 'type' => 0, 'leaderBoardLines' => $entries],
        'laps' => $laps,
        'penalties' => [],
        'post_race_penalties' => [],
    ];
}

/**
 * @return array<string, mixed>
 */
function accLap(int $carId, int $ms, bool $valid = true): array
{
    return ['carId' => $carId, 'driverIndex' => 0, 'laptime' => $ms, 'isValidForBest' => $valid, 'splits' => [30000, 40000, $ms - 70000]];
}

function practiceLine(): string
{
    return accResultLine('261207_183000_FP.json', accDocument('FP', 'monza', [
        accEntry(1001, 35, 'S76561198000000001', 'Ana', 'Lopez', ['bestLap' => 108500, 'lapCount' => 4]),
        accEntry(1002, 0, 'S76561198000000002', 'Bea', 'Ruiz', ['bestLap' => 109900, 'lapCount' => 1]),
    ], [
        accLap(1001, 110000),
        accLap(1002, 109900),
        accLap(1001, 2147483647, false),
        accLap(1001, 108500),
        accLap(1001, 115000, false),
    ]));
}

function raceLine(): string
{
    return accResultLine('261207_190000_R.json', accDocument('R', 'monza', [
        accEntry(1002, 0, 'S76561198000000002', 'Bea', 'Ruiz', ['bestLap' => 108000, 'totalTime' => 330000, 'lapCount' => 3]),
        accEntry(1001, 35, 'S76561198000000001', 'Ana', 'Lopez', ['bestLap' => 109000, 'totalTime' => 332500, 'lapCount' => 3]),
        accEntry(1003, 35, 'S76561198000000003', 'Carla', 'Diaz', ['bestLap' => 112000, 'totalTime' => 226000, 'lapCount' => 2]),
        accEntry(1004, 35, 'S76561198000000004', 'Dani', 'Gil'),
    ], [
        accLap(1002, 112000), accLap(1001, 113000), accLap(1003, 114000),
        accLap(1002, 110000), accLap(1001, 110500), accLap(1003, 112000),
        accLap(1002, 108000), accLap(1001, 109000),
    ]));
}

function ingestAcc(Server $server, array $lines): void
{
    ScriptedEventDriver::$lines = $lines;

    app(IngestServerLogs::class)->handle($server);
}

beforeEach(function () {
    app()->instance(ServerDriverManager::class, new AccScriptedDriverManager);
    ScriptedEventDriver::reset();

    $this->acc = Server::factory()->acc()->create(['is_active' => true]);
    $this->monza = Track::factory()->acc()->create(['token' => 'monza', 'track' => 'monza', 'display' => 'Monza']);
    $this->huracan = Car::factory()->acc(35)->create(['display_name' => 'Lamborghini Huracan GT3 EVO2']);
});

test('a practice file stores its session and the timed laps with their driver, car and validity', function () {
    ingestAcc($this->acc, ['ACC server started', practiceLine()]);

    $session = ServerSession::query()->sole();
    $ana = Driver::query()->where('steam_id', '76561198000000001')->sole();
    $laps = Lap::query()->where('driver_id', $ana->id)->orderBy('lap_number')->get();

    expect($session->server_id)->toBe($this->acc->id)
        ->and($session->type)->toBe(SessionType::Practice)
        ->and($session->track_id)->toBe($this->monza->id)
        ->and($session->week_id)->toBeNull()
        ->and($session->ended_at->toIso8601String())->toBe('2026-12-07T18:30:00+00:00')
        ->and($session->started_at->toIso8601String())->toBe('2026-12-07T18:24:26+00:00')
        ->and(Lap::query()->count())->toBe(4)
        ->and($ana->last_name)->toBe('Ana Lopez')
        ->and($laps->pluck('lap_number')->all())->toBe([1, 3, 4])
        ->and($laps->pluck('lap_ms')->all())->toBe([110000, 108500, 115000])
        ->and($laps->pluck('is_valid')->all())->toBe([true, true, false])
        ->and($laps->pluck('car_id')->unique()->all())->toBe([$this->huracan->id])
        ->and($laps->pluck('track_id')->unique()->all())->toBe([$this->monza->id])
        ->and($laps->last()->recorded_at->toIso8601String())->toBe('2026-12-07T18:30:00+00:00')
        ->and($laps->first()->recorded_at->toIso8601String())->toBe('2026-12-07T18:26:16+00:00')
        ->and(Lap::query()->whereNull('car_id')->count())->toBe(1)
        ->and(BestLap::query()->sole()->only(['track_id', 'car_id', 'lap_ms']))->toBe(['track_id' => $this->monza->id, 'car_id' => $this->huracan->id, 'lap_ms' => 108500]);
});

test('a race file stores the results in leaderboard order and skips cars without laps', function () {
    ingestAcc($this->acc, [raceLine()]);

    $results = RaceResult::query()->with('driver')->orderBy('position')->get();

    expect(ServerSession::query()->sole()->type)->toBe(SessionType::Race)
        ->and($results->map(fn (RaceResult $result): string => $result->driver->last_name)->all())->toBe(['Bea Ruiz', 'Ana Lopez', 'Carla Diaz'])
        ->and($results->pluck('laps_completed')->all())->toBe([3, 3, 2])
        ->and($results->pluck('total_ms')->all())->toBe([330000, 332500, null])
        ->and($results->pluck('gap_ms')->all())->toBe([0, 2500, null])
        ->and($results->pluck('lapped')->all())->toBe([false, false, true])
        ->and($results->pluck('classified')->all())->toBe([true, true, false])
        ->and($results->pluck('best_lap_ms')->all())->toBe([108000, 109000, 112000])
        ->and($results[1]->car_id)->toBe($this->huracan->id)
        ->and($results->pluck('source')->unique()->all())->toBe([ResultSource::Server])
        ->and(Driver::query()->count())->toBe(4);
});

test('reprocessing the same result files duplicates nothing', function () {
    ingestAcc($this->acc, [practiceLine(), raceLine()]);
    LogCursor::query()->delete();
    ingestAcc($this->acc, [practiceLine(), raceLine()]);

    expect(ServerSession::query()->count())->toBe(2)
        ->and(Lap::query()->count())->toBe(12)
        ->and(RaceResult::query()->count())->toBe(3)
        ->and(Driver::query()->count())->toBe(4);
});

test('a circuit missing from the catalog is created inactive and keeps the laps', function () {
    ingestAcc($this->acc, [accResultLine('261207_183000_Q.json', accDocument('Q', 'red_bull_ring', [
        accEntry(1001, 35, 'S76561198000000001', 'Ana', 'Lopez'),
    ], [accLap(1001, 91000)]))]);

    $track = Track::query()->ofGame(Game::Acc)->where('token', 'red_bull_ring')->sole();

    expect($track->active)->toBeFalse()
        ->and($track->proposable)->toBeFalse()
        ->and(ServerSession::query()->sole()->type)->toBe(SessionType::Qualifying)
        ->and(Lap::query()->sole()->track_id)->toBe($track->id);
});

test('each game reads only its own lines', function () {
    $evo = Server::factory()->create(['is_active' => true]);

    ingestAcc($evo, [practiceLine()]);
    ingestAcc($this->acc, file(__DIR__.'/../../Fixtures/logs/practice-session.log', FILE_IGNORE_NEW_LINES));

    expect(Lap::query()->count())->toBe(0)
        ->and(ServerSession::query()->count())->toBe(0)
        ->and(LogCursor::query()->where('server_id', $this->acc->id)->sole()->processor_state)->toBe([]);
});

test('the acc result files are reprocessed from the given date on a backfill', function () {
    ScriptedEventDriver::$lines = [practiceLine(), raceLine()];

    $result = app(IngestServerLogs::class)->backfill($this->acc, CarbonImmutable::parse('2026-12-07 18:45:00', 'UTC'));

    expect($result)->toBe(['lines' => 1, 'laps' => 8])
        ->and(ServerSession::query()->sole()->type)->toBe(SessionType::Race);
});

test('acc laps feed the best laps and the rebuild restores them, but they stay out of last race day', function () {
    ingestAcc($this->acc, [practiceLine(), raceLine()]);
    ServerSession::query()->update(['cycle_index' => 0]);
    $columns = ['track_id', 'car_id', 'driver_id', 'lap_ms'];
    $recorded = BestLap::query()->orderBy('track_id')->orderBy('car_id')->orderBy('driver_id')->get($columns)->toArray();

    expect($recorded)->not->toBeEmpty()
        ->and(array_unique(array_column($recorded, 'track_id')))->toBe([$this->monza->id])
        ->and(app(RebuildBestLaps::class)->handle())->toBe(0);

    BestLap::query()->delete();

    expect(app(RebuildBestLaps::class)->handle())->toBe(count($recorded))
        ->and(BestLap::query()->orderBy('track_id')->orderBy('car_id')->orderBy('driver_id')->get($columns)->toArray())->toBe($recorded)
        ->and(app(HomeStats::class)->lastRaceDay(null, null)['heats'])->toBe([]);
});

test('the acc catalog sync stores its cars apart from the evo ones', function () {
    app()->forgetInstance(ServerDriverManager::class);
    $evo = Car::factory()->create(['internal_name' => '35']);
    accFake(['GET /api/metadata' => Http::response([
        'tracks' => [['id' => 'monza', 'name' => 'Monza', 'dlc' => false, 'pit_boxes' => 29, 'max_slots' => 60]],
        'carGroups' => [['id' => 'GT3', 'name' => 'GT3', 'dlc' => false]],
        'cars' => [
            ['id' => 35, 'name' => 'Lamborghini Huracan GT3 EVO2', 'carGroup' => 'GT3', 'dlc' => false],
            ['id' => 36, 'name' => 'Ford Mustang GT3', 'carGroup' => 'GT3', 'dlc' => true],
        ],
    ])]);
    $other = Car::factory()->acc(99)->create();

    $sync = app(RunCatalogSync::class)->handle(accServer());

    $mustang = Car::query()->ofGame(Game::Acc)->where('internal_name', '36')->sole();

    expect($sync->summary['cars'])->toBe(['created' => 1, 'updated' => 1, 'deactivated' => 1])
        ->and($mustang->category)->toBe('GT3')
        ->and($mustang->is_dlc)->toBeTrue()
        ->and($mustang->display_name)->toBe('Ford Mustang GT3')
        ->and($this->huracan->fresh()->display_name)->toBe('Lamborghini Huracan GT3 EVO2')
        ->and($other->fresh()->active)->toBeFalse()
        ->and($evo->fresh()->active)->toBeTrue()
        ->and(Car::query()->proposable()->pluck('id')->all())->toBe([$evo->id]);
});

test('the acc catalog sync assigns the svg and length of known tracks and leaves evo tracks alone', function () {
    app()->forgetInstance(ServerDriverManager::class);
    $evo = Track::factory()->create(['track' => 'Monza', 'layout' => 'GP', 'svg_slug' => null, 'length_m' => 5793]);
    accFake(['GET /api/metadata' => Http::response([
        'tracks' => [
            ['id' => 'monza', 'name' => 'Monza', 'dlc' => false, 'pit_boxes' => 29, 'max_slots' => 60],
            ['id' => 'watkins_glen', 'name' => 'Watkins Glen', 'dlc' => true, 'pit_boxes' => 30, 'max_slots' => 60],
            ['id' => 'unknown_circuit', 'name' => 'Unknown', 'dlc' => false, 'pit_boxes' => 10, 'max_slots' => 20],
        ],
        'carGroups' => [],
        'cars' => [],
    ])]);

    app(RunCatalogSync::class)->handle(accServer());

    $tracks = Track::query()->ofGame(Game::Acc)->get()->keyBy('token');

    expect($tracks['monza']->svg_slug)->toBe('monza-gp')
        ->and($tracks['monza']->length_m)->toBe(5793)
        ->and($tracks['watkins_glen']->svg_slug)->toBe('watkins-glen-gp-inner-loop')
        ->and($tracks['watkins_glen']->length_m)->toBe(5552)
        ->and($tracks['unknown_circuit']->svg_slug)->toBeNull()
        ->and($tracks['unknown_circuit']->length_m)->toBeNull()
        ->and($evo->fresh()->svg_slug)->toBeNull();
});

test('every acc track in the data file points to an svg that exists', function () {
    $missing = collect(SyncAccCatalog::trackAssets())
        ->reject(fn (array $asset): bool => app(TrackSvg::class)->has($asset['svg_slug']))
        ->keys()
        ->all();

    expect($missing)->toBe([]);
});
