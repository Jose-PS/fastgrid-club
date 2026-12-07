<?php

declare(strict_types=1);

use App\Integration\Server\AccDriver;
use App\Integration\Server\ServerDriverManager;
use App\Models\Server;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

const ACC_URL = 'http://acc.test:8090';
const ACC_TOKEN = 'acc-token-xyz';

function accServer(): Server
{
    config(['servers.acc' => ['url' => ACC_URL, 'token' => ACC_TOKEN]]);

    return Server::query()->where('slug', 'acc')->sole();
}

function accDriver(): AccDriver
{
    $driver = app(ServerDriverManager::class)->for(accServer());

    assert($driver instanceof AccDriver);

    return $driver;
}

/**
 * @return array<string, mixed>
 */
function accForm(): array
{
    return [
        'serverName' => 'FastGrid | Vote next week',
        'password' => 'entry-secret-123',
        'track' => 'monza',
        'carGroup' => 'GT3',
        'maxCarSlots' => 30,
        'ambientTemp' => 22,
        'cloudLevel' => 0.1,
        'rain' => 0.0,
        'weatherRandomness' => 1,
        'preRaceWaitingTimeSeconds' => 80,
        'sessionOverTimeSeconds' => 180,
        'sessions' => [
            ['hourOfDay' => 10, 'dayOfWeekend' => 1, 'timeMultiplier' => 1, 'sessionType' => 'P', 'sessionDurationMinutes' => 20],
            ['hourOfDay' => 14, 'dayOfWeekend' => 3, 'timeMultiplier' => 2, 'sessionType' => 'R', 'sessionDurationMinutes' => 30],
        ],
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 */
function accFake(array $overrides = []): void
{
    Sleep::fake();
    Http::preventStrayRequests();

    Http::fake(function (Request $request) use ($overrides) {
        $key = $request->method().' '.parse_url($request->url(), PHP_URL_PATH);

        if (array_key_exists($key, $overrides)) {
            return $overrides[$key];
        }

        return match ($key) {
            'GET /api/server/status' => Http::response(['running' => true, 'state' => 'running', 'pid' => 12, 'last_exit_code' => null]),
            'GET /api/server/live' => Http::response(['running' => true, 'players' => 1, 'drivers' => [
                ['car_id' => 1001, 'name' => 'Driver', 'car' => 35, 'number' => 93, 'laps' => 0, 'last_lap_ms' => null, 'best_lap_ms' => null],
            ]]),
            'GET /api/metadata' => Http::response([
                'tracks' => [
                    ['id' => 'monza', 'name' => 'Monza', 'dlc' => false, 'pit_boxes' => 29, 'max_slots' => 60],
                    ['id' => 'kyalami', 'name' => 'Kyalami', 'dlc' => true, 'pit_boxes' => 40, 'max_slots' => 40],
                ],
                'carGroups' => [['id' => 'GT3', 'name' => 'GT3', 'dlc' => false], ['id' => 'GT2', 'name' => 'GT2', 'dlc' => true]],
            ]),
            'GET /api/config' => Http::response(['form' => accForm(), 'config_path' => '/data/acc_config.json']),
            'POST /api/server/apply' => Http::response(['ok' => true, 'restarted' => false]),
            default => Http::response(['error' => 'not found'], 404),
        };
    });
}
