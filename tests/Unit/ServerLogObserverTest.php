<?php

declare(strict_types=1);

use App\Integration\Server\Log\Data\LogProcessingResult;
use App\Integration\Server\Log\Events\ObservedCarLocation;
use App\Integration\Server\Log\Events\ObservedDriverJoined;
use App\Integration\Server\Log\Events\ObservedDriverLeft;
use App\Integration\Server\Log\Events\ObservedLap;
use App\Integration\Server\Log\Events\ObservedSession;
use App\Integration\Server\Log\Events\ObserverEvent;
use App\Integration\Server\Log\Events\ObserverStatus;
use App\Integration\Server\Log\LogLineParser;
use App\Integration\Server\Log\LogProcessor;
use Carbon\CarbonImmutable;

const OBSERVED_CAR = '444f7c152ec59e4d-1790b90b1891dd85';

function observerLine(string $json, string $time = '19:37:39.060'): string
{
    return "[2026-12-15 {$time}] [observer] [info] {$json}";
}

function observerLines(): array
{
    return file(__DIR__.'/../Fixtures/logs/synthetic/observer-laps.log', FILE_IGNORE_NEW_LINES);
}

/**
 * @param  list<list<string>>  $pages
 * @return list<LogProcessingResult>
 */
function processPages(array $pages): array
{
    $results = [];
    $state = [];

    foreach ($pages as $lines) {
        $processor = new LogProcessor;
        $processor->importState(json_decode(json_encode($state, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR));
        $results[] = $processor->process($lines);
        $state = $processor->exportState();
    }

    return $results;
}

it('parses every observer event', function (string $json, ObserverEvent $expected) {
    expect((new LogLineParser)->parse(observerLine($json)))->toEqual($expected);
})->with(function (): array {
    $at = CarbonImmutable::parse('2026-12-15 19:37:39.060', 'UTC');
    $car = '"car_id":"'.OBSERVED_CAR.'"';

    return [
        'driver_joined' => ['{"type":"driver_joined",'.$car.',"steam_id":"76561198000000001","name":" José ","connection":26,"car_model":"Porsche 911 Turbo 3.6 (964)","car_brand":"Porsche"}', new ObservedDriverJoined(OBSERVED_CAR, '76561198000000001', 'José', 'Porsche 911 Turbo 3.6 (964)', 'Porsche', $at)],
        'driver_joined without details' => ['{"type":"driver_joined",'.$car.',"steam_id":"76561198000000001","name":""}', new ObservedDriverJoined(OBSERVED_CAR, '76561198000000001', null, null, null, $at)],
        'car_location' => ['{"type":"car_location",'.$car.',"location":"track","raw":4}', new ObservedCarLocation(OBSERVED_CAR, 'track', $at)],
        'lap' => ['{"type":"lap",'.$car.',"lap_ms":113034,"valid":true,"lap_id":"408371945647271936","sectors":[22317,46080,44637]}', new ObservedLap(OBSERVED_CAR, 113034, true, '408371945647271936', [22317, 46080, 44637], $at)],
        'driver_left' => ['{"type":"driver_left",'.$car.'}', new ObservedDriverLeft(OBSERVED_CAR, $at)],
        'session' => ['{"type":"session","session":"Qualifying","track":"Donington Park"}', new ObservedSession('Qualifying', 'Donington Park', $at)],
        'observer' => ['{"type":"observer","state":"disconnected"}', new ObserverStatus(false, $at)],
    ];
});

it('ignores broken or unknown observer events', function (string $json) {
    expect((new LogLineParser)->parse(observerLine($json)))->toBeNull();
})->with([
    'truncated' => '{"type":"lap","car_id":"444f',
    'not an object' => '42',
    'without type' => '{"car_id":"'.OBSERVED_CAR.'"}',
    'unknown type' => '{"type":"weather","car_id":"'.OBSERVED_CAR.'"}',
    'type of another kind' => '{"type":["lap"]}',
    'bad car id' => '{"type":"driver_left","car_id":12}',
    'bad steam id' => '{"type":"driver_joined","car_id":"'.OBSERVED_CAR.'","steam_id":"abc"}',
    'lap without validity' => '{"type":"lap","car_id":"'.OBSERVED_CAR.'","lap_ms":113034}',
    'a log message' => 'New lap carId '.OBSERVED_CAR.': 01:53.034',
]);

it('completes the laps in either order and wherever the page is cut', function (bool $observerFirst) {
    $lines = observerLines();

    if ($observerFirst) {
        [$lines[5], $lines[6], $lines[7], $lines[8]] = [$lines[6], $lines[5], $lines[8], $lines[7]];
    }

    foreach (range(0, count($lines)) as $cut) {
        $results = processPages([array_slice($lines, 0, $cut), array_slice($lines, $cut)]);
        $validity = [];

        foreach ($results as $result) {
            foreach ($result->laps as $lap) {
                $validity[$lap->sourceHash] = $lap->isValid;
                expect($lap->carModel)->toBe('Porsche 911 Turbo 3.6 (964)');
            }

            foreach ($result->corrections as $correction) {
                expect($validity)->toHaveKey($correction->sourceHash);
                $validity[$correction->sourceHash] = $correction->isValid;
            }
        }

        expect(array_values($validity))->toBe([true, false]);
    }
})->with(['log first' => false, 'observer first' => true]);

it('matches a lap only with the same car, the same time and a close moment', function (string $carId, int $lapMs, string $time, bool $matches) {
    $result = (new LogProcessor)->process([
        observerLines()[2],
        observerLines()[5],
        observerLine('{"type":"lap","car_id":"'.$carId.'","lap_ms":'.$lapMs.',"valid":false}', $time),
    ]);

    expect($result->laps[0]->isValid)->toBe(! $matches);
})->with([
    'one millisecond away' => [OBSERVED_CAR, 113035, '19:37:39.060', true],
    'two milliseconds away' => [OBSERVED_CAR, 113036, '19:37:39.060', false],
    'another car' => ['aaaa-bbbb', 113034, '19:37:39.060', false],
    'a minute later' => [OBSERVED_CAR, 113034, '19:38:39.026', true],
    'over a minute later' => [OBSERVED_CAR, 113034, '19:38:39.027', false],
]);

it('keeps a lap closed after a teleport invalid even if the observer calls it valid', function () {
    $lines = observerLines();
    $teleport = '[2026-12-15 19:37:00.000] [gameplay] [info] Teleporting '.OBSERVED_CAR.' pos 3';

    $result = (new LogProcessor)->process([$lines[2], $teleport, $lines[5], $lines[6]]);

    expect($result->laps[0]->isValid)->toBeFalse();
});

it('welcomes once per connection on the first time on track, also across sessions and observer reconnections', function () {
    $lines = observerLines();
    $left = observerLine('{"type":"driver_left","car_id":"'.OBSERVED_CAR.'"}');
    $destroyed = '[2026-12-15 19:40:00.000] [server] [info] [ServerVehicleSystem]['.OBSERVED_CAR."] Destroying Car(1) By ID (Driver 1\t76561198000000001)";
    $created = '[2026-12-15 19:40:00.100] [server] [info] [ServerVehicleSystem]['.OBSERVED_CAR."] Creating Car (Driver 1\t76561198000000001)";

    [$inBox, $onTrack, $later] = processPages([
        [$lines[0], $lines[2], $lines[3], $destroyed, $created],
        [$lines[4], $lines[3], $lines[4]],
        [$left, $destroyed, $created, $lines[0], $lines[2], $lines[4]],
    ]);

    expect($inBox->joins)->toBe([])
        ->and($onTrack->joins)->toHaveCount(1)
        ->and($onTrack->joins[0]->joinedAt->format('H:i:s'))->toBe('19:35:40')
        ->and($onTrack->joins[0]->carModel)->toBe('Porsche 911 Turbo 3.6 (964)')
        ->and($later->joins)->toBe([]);
});

it('does not welcome twice when the log also writes the connection line', function (bool $observerConnected, string $expectedTime) {
    $lines = observerLines();
    $connected = '[2026-12-15 19:35:15.000] [gameplay] [info] 76561198000000001 connected (true) on car ks_porsche_964_turbo_3_6, with new carId '.OBSERVED_CAR;

    $joins = (new LogProcessor)->process([...($observerConnected ? [$lines[0]] : []), $connected, $lines[2], $lines[4]])->joins;

    expect($joins)->toHaveCount(1)->and($joins[0]->joinedAt->format('H:i:s'))->toBe($expectedTime);
})->with(['with observer' => [true, '19:35:40'], 'without observer' => [false, '19:35:15']]);

it('prefers the observer name over the log name', function () {
    $created = '[2026-12-15 19:35:30.000] [server] [info] [ServerVehicleSystem]['.OBSERVED_CAR."] Creating Car (Old Nick\t76561198000000001)";

    expect((new LogProcessor)->process([observerLines()[2], $created])->drivers[0]->name)->toBe('Driver 1');
});

it('remembers the observed session until the server restarts', function () {
    $processor = new LogProcessor;
    $processor->process(observerLines());

    expect($processor->exportState())
        ->observed_session->toBe(['session' => 'Qualifying', 'track' => 'Donington Park'])
        ->observer_connected->toBeTrue();

    $processor->process(['[2026-12-15 20:00:00.000] [server] [info] loading season']);

    expect($processor->exportState())->observed_session->toBeNull()->observer_connected->toBeFalse();
});
