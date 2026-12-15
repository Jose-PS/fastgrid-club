<?php

declare(strict_types=1);

use App\Actions\Servers\IngestServerLogs;
use App\Actions\Servers\PollServer;
use App\Actions\Servers\WelcomeDriver;
use App\Enums\WeekStatus;
use App\Integration\Server\Data\LiveDriver;
use App\Integration\Server\Data\LiveSnapshot;
use App\Integration\Server\Data\LogEvent;
use App\Integration\Server\Data\LogEvents;
use App\Integration\Server\Data\OperationResult;
use App\Integration\Server\FakeDriver;
use App\Integration\Server\ServerCircuitBreaker;
use App\Integration\Server\ServerDriver;
use App\Integration\Server\ServerDriverManager;
use App\Jobs\SendWelcomeMessage;
use App\Models\Alert;
use App\Models\BestLap;
use App\Models\Car;
use App\Models\Driver;
use App\Models\IntegrationEvent;
use App\Models\Lap;
use App\Models\RaceResult;
use App\Models\Server;
use App\Models\Track;
use App\Models\User;
use App\Models\Week;
use App\Support\PublicStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

const BOT_STEAM_ID = '76561198000000099';
const WELCOMED_STEAM_ID = '76561198000000003';
const WELCOMED_CAR = 'ks_chevrolet_camaro_zl1';

final class WelcomeTestDriver extends FakeDriver
{
    /** @var list<string> */
    public array $lines = [];

    /** @var list<string> */
    public array $names = [];

    public bool $chatFails = false;

    public function logEvents(int $afterId, int $limit): LogEvents
    {
        $events = [];

        foreach (array_slice($this->lines, $afterId, $limit) as $index => $line) {
            $events[] = new LogEvent($afterId + $index + 1, $line);
        }

        return new LogEvents($events, 1, count($this->lines));
    }

    public function live(): LiveSnapshot
    {
        return new LiveSnapshot(true, count($this->names), array_map(
            static fn (string $name): LiveDriver => new LiveDriver('car', $name, null, 0, null, null),
            $this->names,
        ));
    }

    public function sendChat(string $message): OperationResult
    {
        return $this->chatFails ? new OperationResult(false, 'chat: HTTP 503') : parent::sendChat($message);
    }
}

function welcomeFixture(string $name): array
{
    return file(__DIR__.'/../../Fixtures/logs/'.$name, FILE_IGNORE_NEW_LINES);
}

function welcomeWeek(Server $server, Car $car): Track
{
    $practice = Track::factory()->practice()->create(['display' => 'Imola GP']);
    $race = Track::factory()->pairedWith($practice)->create(['display' => 'Imola GP']);
    Week::factory()->for($server)->status(WeekStatus::Active)->create(['track_id' => $race->id])->cars()->attach($car->id);

    return $practice;
}

function welcomeNow(Server $server, ?CarbonImmutable $joinedAt = null, string $steamId = WELCOMED_STEAM_ID): void
{
    app(WelcomeDriver::class)->handle($server, $steamId, WELCOMED_CAR, $joinedAt ?? CarbonImmutable::now());
}

beforeEach(function () {
    config(['mvp.chat_bot' => ['steam_id' => BOT_STEAM_ID, 'name' => 'Admin']]);
    $this->travelTo(CarbonImmutable::parse('2026-11-02 18:38:00', 'UTC'));

    $this->driver = new WelcomeTestDriver;
    app()->instance(ServerDriverManager::class, new class($this->driver) extends ServerDriverManager
    {
        public function __construct(private readonly ServerDriver $driver) {}

        public function for(Server $server): ServerDriver
        {
            return $this->driver;
        }
    });

    $this->server = Server::factory()->create(['is_active' => true]);
    $this->car = Car::factory()->create(['display_name' => 'Camaro ZL1', 'runtime_name' => WELCOMED_CAR]);
});

test('a recent join sends exactly one message and the older ones none', function () {
    $track = welcomeWeek($this->server, $this->car);
    BestLap::factory()->create(['track_id' => $track->id, 'car_id' => $this->car->id, 'lap_ms' => 60000, 'driver_id' => Driver::factory()->create(['last_name' => 'Luis'])->id]);
    $this->driver->lines = welcomeFixture('reconnect.log');

    app(IngestServerLogs::class)->handle($this->server);
    app(IngestServerLogs::class)->handle($this->server);

    expect($this->driver->chatMessages)->toHaveCount(1)
        ->and($this->driver->chatMessages[0])->toStartWith('Welcome Driver 3! Camaro ZL1 @ Imola GP record: 1:00.000 (Luis). Your best: ')
        ->and(Lap::query()->count())->toBe(22);
});

test('a session change does not dispatch a welcome', function () {
    Queue::fake();
    $this->travelTo(CarbonImmutable::parse('2026-11-02 17:13:00', 'UTC'));
    $this->driver->lines = welcomeFixture('race-weekend.log');

    app(IngestServerLogs::class)->handle($this->server);

    Queue::assertNothingPushed();
});

test('a backfill never dispatches a welcome', function () {
    Queue::fake();
    $this->driver->lines = welcomeFixture('reconnect.log');

    app(IngestServerLogs::class)->backfill($this->server, CarbonImmutable::parse('2026-11-01', 'UTC'));

    Queue::assertNothingPushed();
});

test('a queue failure does not break the ingest', function () {
    Queue::shouldReceive('connection')->andThrow(new RuntimeException('queue down'));
    $this->driver->lines = welcomeFixture('reconnect.log');

    app(IngestServerLogs::class)->handle($this->server);

    expect(Lap::query()->count())->toBe(22)->and(IntegrationEvent::query()->count())->toBe(0);
});

test('old joins, the bot, acc servers and a missing bot get no message', function () {
    $now = CarbonImmutable::now();

    welcomeNow($this->server, $now->subSeconds(181));
    welcomeNow($this->server, $now, BOT_STEAM_ID);
    welcomeNow(Server::factory()->acc()->create(), $now);
    config(['mvp.chat_bot.steam_id' => null]);
    welcomeNow($this->server, $now);

    expect($this->driver->chatMessages)->toBe([]);
});

test('a driver is not welcomed twice within a minute but is on every later join', function () {
    welcomeNow($this->server);
    $this->travel(59)->seconds();
    welcomeNow($this->server, CarbonImmutable::now());
    expect($this->driver->chatMessages)->toHaveCount(1);

    welcomeNow(Server::factory()->create());
    expect($this->driver->chatMessages)->toHaveCount(2);

    $this->travel(2)->seconds();
    welcomeNow($this->server, CarbonImmutable::now());
    expect($this->driver->chatMessages)->toHaveCount(3);
});

test('the record comes from the paired circuit and hides who opted out', function (array $driver, ?bool $showInRankings) {
    $track = welcomeWeek($this->server, $this->car);
    $holder = Driver::factory()->create(['last_name' => 'Luis', ...$driver, 'user_id' => $showInRankings === null ? null : User::factory()->create(['show_in_rankings' => $showInRankings])->id]);
    BestLap::factory()->create(['track_id' => $track->id, 'car_id' => $this->car->id, 'lap_ms' => 102345, 'driver_id' => $holder->id]);
    Driver::factory()->create(['steam_id' => WELCOMED_STEAM_ID, 'last_name' => 'Ana']);

    welcomeNow($this->server);

    expect($this->driver->chatMessages)->toBe(["Welcome Ana! Camaro ZL1 @ Imola GP record: 1:42.345. Vote next week's track at fastgrid.club"]);
})->with([
    'hidden driver' => [['hidden' => true], null],
    'user out of the rankings' => [[], false],
]);

test('the record holder is told so, also with a variant of the same car', function () {
    $track = welcomeWeek($this->server, $this->car);
    $variant = Car::factory()->create(['display_name' => 'Camaro ZL1 1LE', 'runtime_name' => WELCOMED_CAR]);
    $ana = Driver::factory()->create(['steam_id' => WELCOMED_STEAM_ID, 'last_name' => 'Ana']);
    BestLap::factory()->create(['track_id' => $track->id, 'car_id' => $variant->id, 'lap_ms' => 102345, 'driver_id' => $ana->id]);

    welcomeNow($this->server);

    expect($this->driver->chatMessages)->toBe(["Welcome Ana! Camaro ZL1 @ Imola GP record: 1:42.345 (Ana). You hold the record! Vote next week's track at fastgrid.club"]);
});

test('a chat failure is only logged, without the message, and still counts as welcomed', function () {
    Log::spy();
    $this->driver->chatFails = true;
    Driver::factory()->create(['steam_id' => WELCOMED_STEAM_ID, 'last_name' => 'Ana']);

    welcomeNow($this->server);
    welcomeNow($this->server);

    Log::shouldHaveReceived('warning')->with('Welcome message not sent', ['server_id' => $this->server->id, 'error' => 'chat: HTTP 503'])->once();
    expect(IntegrationEvent::query()->count())->toBe(0)
        ->and(Alert::query()->count())->toBe(0)
        ->and(app(ServerCircuitBreaker::class)->consecutiveFailures($this->server))->toBe(0);
});

test('the ingest ignores everything from the bot', function () {
    Queue::fake();
    config(['mvp.chat_bot.steam_id' => WELCOMED_STEAM_ID]);
    welcomeWeek($this->server, $this->car);
    $this->driver->lines = welcomeFixture('reconnect.log');

    app(IngestServerLogs::class)->handle($this->server);

    expect(Driver::query()->orderBy('steam_id')->pluck('steam_id')->all())->toBe(['76561198000000004', '76561198000000005'])
        ->and(Lap::query()->count())->toBe(10)
        ->and(BestLap::query()->count())->toBe(1)
        ->and(RaceResult::query()->count())->toBe(1);
    Queue::assertNotPushed(SendWelcomeMessage::class);
});

test('the public counter leaves the bot out on evo only', function () {
    $acc = Server::factory()->acc()->create(['is_active' => true]);
    $this->driver->names = ['Ana', 'Admin', 'Admin'];
    $now = CarbonImmutable::now();

    $count = function (Server $server) use ($now): int {
        app(PollServer::class)->handle($server, $now);

        return app(PublicStatus::class)->live($server, null, $now)['players'];
    };

    expect($count($this->server))->toBe(2)
        ->and($count($acc))->toBe(3);

    config(['mvp.chat_bot.steam_id' => '']);
    expect($count($this->server))->toBe(3);
});

test('a driver without a known car gets the generic greeting', function () {
    welcomeWeek($this->server, $this->car);
    Car::factory()->create(['runtime_name' => null]);
    Driver::factory()->create(['steam_id' => WELCOMED_STEAM_ID, 'last_name' => 'Ana']);

    app(WelcomeDriver::class)->handle($this->server, WELCOMED_STEAM_ID, null, CarbonImmutable::now());

    expect($this->driver->chatMessages)->toBe(["Welcome Ana! Vote next week's track at fastgrid.club"]);
});
