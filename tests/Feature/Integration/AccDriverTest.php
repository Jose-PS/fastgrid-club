<?php

declare(strict_types=1);

use App\Actions\Servers\PollServer;
use App\Enums\AccSessionType;
use App\Enums\ServerDriverType;
use App\Integration\Server\AccDriver;
use App\Integration\Server\Data\AccConfig;
use App\Integration\Server\Data\AccSession;
use App\Integration\Server\Log\SessionType;
use App\Integration\Server\ServerDriverException;
use App\Integration\Server\ServerDriverManager;
use App\Models\Server;
use App\Support\ServerSnapshot;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/AccHelpers.php';

test('the manager resolves the acc agent driver from its config entry', function () {
    expect(accDriver())->toBeInstanceOf(AccDriver::class);

    config(['servers.acc' => null]);

    expect(fn () => app(ServerDriverManager::class)->for(Server::query()->where('slug', 'acc')->sole()))
        ->toThrow(ServerDriverException::class, 'acc_agent: no hay entrada de config/servers.php para el servidor acc');
});

test('the acc server row is created inactive with the acc agent driver', function () {
    $server = Server::query()->where('slug', 'acc')->sole();

    expect($server->driver)->toBe(ServerDriverType::AccAgent)
        ->and($server->is_active)->toBeFalse()
        ->and($server->planning_paused)->toBeTrue()
        ->and($server->credentials_ref)->toBe('acc');
});

test('the acc driver authenticates with the bearer token and maps status and live', function () {
    accFake();

    $driver = accDriver();
    $status = $driver->status();
    $live = $driver->live();

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer '.ACC_TOKEN) && str_starts_with($request->url(), ACC_URL));

    expect($status->running)->toBeTrue()
        ->and($status->state)->toBe('running')
        ->and($live->players)->toBe(1)
        ->and($live->drivers[0]->carRef)->toBe('35')
        ->and($live->drivers[0]->number)->toBe(93)
        ->and($live->drivers[0]->bestLapMs)->toBeNull();
});

test('the acc live maps the session and phase the agent reports', function () {
    accFake(['GET /api/server/live' => Http::response(['running' => true, 'players' => 3, 'session' => 'qualifying', 'phase' => 'Qualifying 12:30', 'drivers' => []])]);

    $live = accDriver()->live();

    expect($live->session)->toBe(SessionType::Qualifying)
        ->and($live->phase)->toBe('Qualifying 12:30');
});

test('the acc live has no session or phase from an agent that does not send them', function (array $payload) {
    accFake(['GET /api/server/live' => Http::response(['running' => true, 'players' => 0, 'drivers' => []] + $payload)]);

    $live = accDriver()->live();

    expect($live->session)->toBeNull()
        ->and($live->phase)->toBeNull();
})->with([
    'older agent without the fields' => [[]],
    'unknown session' => [['session' => 'warmup', 'phase' => null]],
]);

test('a poll stores the acc live session in the snapshot', function () {
    accFake(['GET /api/server/live' => Http::response(['running' => true, 'players' => 2, 'session' => 'race', 'drivers' => []])]);
    $server = accServer();

    app(PollServer::class)->handle($server);

    expect(app(ServerSnapshot::class)->read($server)['session'])->toBe('race');
});

test('the acc driver maps the metadata into its own catalog', function () {
    accFake();

    $catalog = accDriver()->accCatalog();

    expect($catalog->tracks)->toHaveCount(2)
        ->and($catalog->tracks[1]->id)->toBe('kyalami')
        ->and($catalog->tracks[1]->isDlc)->toBeTrue()
        ->and($catalog->tracks[0]->maxSlots)->toBe(60)
        ->and(array_map(fn ($group) => [$group->id, $group->isDlc], $catalog->carGroups))->toBe([['GT3', false], ['GT2', true]]);
});

test('the acc driver reads the config form', function () {
    accFake();

    $config = accDriver()->accConfig();

    expect($config->track)->toBe('monza')
        ->and($config->carGroup)->toBe('GT3')
        ->and($config->cloudLevel)->toBe(0.1)
        ->and($config->sessions)->toHaveCount(2)
        ->and($config->sessions[1]->sessionType)->toBe(AccSessionType::Race)
        ->and($config->sessions[1]->dayOfWeekend)->toBe(3)
        ->and($config->toForm())->toBe(accForm());
});

test('applying sends the form with the entry password and never an admin password', function () {
    accFake();

    $config = AccConfig::fromForm(accForm());
    $result = accDriver()->applyAcc($config);

    expect($result->ok)->toBeTrue();

    Http::assertSent(function (Request $request): bool {
        if ($request->method() !== 'POST' || ! str_ends_with($request->url(), '/api/server/apply')) {
            return false;
        }

        $form = $request->data()['form'];

        return $form['password'] === 'entry-secret-123'
            && $form['sessions'][0]['sessionType'] === 'P'
            && ! array_key_exists('adminPassword', $form)
            && ! str_contains(strtolower((string) json_encode($form)), 'admin');
    });
});

test('a rejected form throws with the agent message without leaking the entry password', function () {
    accFake(['POST /api/server/apply' => Http::response(['error' => 'invalid track for password entry-secret-123'], 400)]);

    $config = new AccConfig('FastGrid', 'entry-secret-123', 'nowhere', 'GT3', 30, 22, 0.1, 0.0, 1, 80, 180, [
        new AccSession(AccSessionType::Practice, 20, 10, 1, 1),
    ]);

    try {
        accDriver()->applyAcc($config);
        $this->fail('applyAcc should throw');
    } catch (ServerDriverException $exception) {
        expect($exception->getMessage())->toBe('acc_agent apply: HTTP 400: invalid track for password [redacted]');
    }
});

test('the evo configuration methods are refused by the acc driver', function () {
    accFake();

    expect(fn () => accDriver()->catalog())->toThrow(ServerDriverException::class, 'use accCatalog()')
        ->and(fn () => accDriver()->editableConfig())->toThrow(ServerDriverException::class, 'use accConfig()');

    Http::assertNothingSent();
});

test('the acc driver refuses chat messages without calling the agent', function () {
    accFake();

    expect(accDriver()->sendChat('Hi')->ok)->toBeFalse();

    Http::assertNothingSent();
});
