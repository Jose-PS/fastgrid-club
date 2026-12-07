<?php

declare(strict_types=1);

namespace App\Integration\Server\Log;

use App\Integration\Server\Log\Data\AccResultLap;
use App\Integration\Server\Log\Data\AccResultSession;
use App\Integration\Server\Log\Data\AccResultStanding;
use App\Integration\Server\Log\Data\SeenDriver;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use JsonException;

class AccResultParser
{
    public const PREFIX = 'ACC_RESULT';

    public const NO_TIME = 2147483647;

    private const FILE_PATTERN = '/^(\d{6}_\d{6})_(FP|Q|R)\.json$/';

    public function endedAt(string $line): ?CarbonImmutable
    {
        if (preg_match('/^\s*'.self::PREFIX.'\s+(\S+)\s/', $line, $matches) !== 1) {
            return null;
        }

        return $this->fileEnd($matches[1]);
    }

    public function parse(string $line): ?AccResultSession
    {
        if (preg_match('/^\s*'.self::PREFIX.'\s+(\S+)\s+(\{.*\})\s*$/s', $line, $matches) !== 1) {
            return null;
        }

        $fileName = $matches[1];
        $endedAt = $this->fileEnd($fileName);

        try {
            $document = json_decode($matches[2], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if ($endedAt === null || ! is_array($document)) {
            return null;
        }

        $type = $this->sessionType($document['sessionType'] ?? null) ?? $this->sessionType($this->fileSuffix($fileName));
        $trackName = $document['trackName'] ?? null;

        if ($type === null || ! is_string($trackName) || $trackName === '') {
            return null;
        }

        $cars = $this->cars($document);
        ['laps' => $laps, 'discarded' => $discarded] = $this->laps($document, $cars, $fileName, $endedAt);
        $startedAt = $laps === [] ? $endedAt : $this->startOf($laps, $endedAt);

        return new AccResultSession(
            fileName: $fileName,
            type: $type,
            trackName: $trackName,
            startedAt: $startedAt,
            endedAt: $endedAt,
            sourceHash: hash('sha256', self::PREFIX.'|'.$fileName),
            laps: $laps,
            standings: $this->standings($document),
            drivers: $this->drivers($cars, $startedAt, $endedAt),
            lapsDiscarded: $discarded,
        );
    }

    private function fileEnd(string $fileName): ?CarbonImmutable
    {
        if (preg_match(self::FILE_PATTERN, $fileName, $matches) !== 1) {
            return null;
        }

        try {
            $instant = CarbonImmutable::createFromFormat('!ymd_His', $matches[1], 'UTC');
        } catch (InvalidFormatException) {
            return null;
        }

        return $instant instanceof CarbonImmutable ? $instant : null;
    }

    private function fileSuffix(string $fileName): ?string
    {
        return preg_match(self::FILE_PATTERN, $fileName, $matches) === 1 ? $matches[2] : null;
    }

    private function sessionType(mixed $code): ?SessionType
    {
        return match ($code) {
            'FP' => SessionType::Practice,
            'Q' => SessionType::Qualifying,
            'R' => SessionType::Race,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<int, array{model: int, drivers: list<array{steamId: string|null, name: string|null}>}>
     */
    private function cars(array $document): array
    {
        $cars = [];

        foreach ($this->leaderboard($document) as $line) {
            $car = $line['car'] ?? null;

            if (! is_array($car) || ! is_int($car['carId'] ?? null) || ! is_int($car['carModel'] ?? null)) {
                continue;
            }

            $cars[$car['carId']] = [
                'model' => $car['carModel'],
                'drivers' => array_map(
                    fn (mixed $driver): array => is_array($driver) ? $this->person($driver) : ['steamId' => null, 'name' => null],
                    array_values((array) ($car['drivers'] ?? [])),
                ),
            ];
        }

        return $cars;
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array<int, array{model: int, drivers: list<array{steamId: string|null, name: string|null}>}>  $cars
     * @return array{laps: list<AccResultLap>, discarded: int}
     */
    private function laps(array $document, array $cars, string $fileName, CarbonImmutable $endedAt): array
    {
        $kept = [];
        $discarded = 0;
        $counters = [];

        foreach (array_values((array) ($document['laps'] ?? [])) as $lap) {
            if (! is_array($lap) || ! is_int($lap['carId'] ?? null)) {
                $discarded++;

                continue;
            }

            $carId = $lap['carId'];
            $index = $counters[$carId] ?? 0;
            $counters[$carId] = $index + 1;

            $lapMs = $lap['laptime'] ?? null;
            $steamId = $cars[$carId]['drivers'][(int) ($lap['driverIndex'] ?? 0)]['steamId'] ?? null;

            if (! is_int($lapMs) || $lapMs <= 0 || $lapMs >= self::NO_TIME || $steamId === null) {
                $discarded++;

                continue;
            }

            $kept[] = [
                'carId' => $carId,
                'carModel' => $cars[$carId]['model'],
                'steamId' => $steamId,
                'lapNumber' => $index + 1,
                'lapMs' => $lapMs,
                'isValid' => ($lap['isValidForBest'] ?? false) === true,
                'sourceHash' => hash('sha256', self::PREFIX."|{$fileName}|{$carId}|{$index}"),
            ];
        }

        $remaining = [];

        foreach ($kept as $lap) {
            $remaining[$lap['carId']] = ($remaining[$lap['carId']] ?? 0) + $lap['lapMs'];
        }

        $laps = [];

        foreach ($kept as $lap) {
            $remaining[$lap['carId']] -= $lap['lapMs'];

            $laps[] = new AccResultLap(
                carId: $lap['carId'],
                carModel: $lap['carModel'],
                steamId: $lap['steamId'],
                lapNumber: $lap['lapNumber'],
                lapMs: $lap['lapMs'],
                isValid: $lap['isValid'],
                recordedAt: $endedAt->subMilliseconds($remaining[$lap['carId']]),
                sourceHash: $lap['sourceHash'],
            );
        }

        return ['laps' => $laps, 'discarded' => $discarded];
    }

    /**
     * @param  non-empty-list<AccResultLap>  $laps
     */
    private function startOf(array $laps, CarbonImmutable $endedAt): CarbonImmutable
    {
        $driven = [];

        foreach ($laps as $lap) {
            $driven[$lap->carId] = ($driven[$lap->carId] ?? 0) + $lap->lapMs;
        }

        return $endedAt->subMilliseconds(max($driven));
    }

    /**
     * @param  array<string, mixed>  $document
     * @return list<AccResultStanding>
     */
    private function standings(array $document): array
    {
        $standings = [];

        foreach ($this->leaderboard($document) as $line) {
            $car = $line['car'] ?? null;
            $timing = $line['timing'] ?? null;

            if (! is_array($car) || ! is_int($car['carModel'] ?? null) || ! is_array($timing)) {
                continue;
            }

            $drivers = array_values((array) ($car['drivers'] ?? []));
            $current = is_array($line['currentDriver'] ?? null) ? $line['currentDriver'] : ($drivers[0] ?? null);
            $steamId = is_array($current) ? $this->person($current)['steamId'] : null;
            $lapCount = is_int($timing['lapCount'] ?? null) ? $timing['lapCount'] : 0;

            if ($steamId === null || $lapCount <= 0) {
                continue;
            }

            $standings[] = new AccResultStanding(
                steamId: $steamId,
                carModel: $car['carModel'],
                lapCount: $lapCount,
                totalMs: $this->time($timing['totalTime'] ?? null),
                bestLapMs: $this->time($timing['bestLap'] ?? null),
            );
        }

        return $standings;
    }

    /**
     * @param  array<int, array{model: int, drivers: list<array{steamId: string|null, name: string|null}>}>  $cars
     * @return list<SeenDriver>
     */
    private function drivers(array $cars, CarbonImmutable $startedAt, CarbonImmutable $endedAt): array
    {
        $seen = [];

        foreach ($cars as $car) {
            foreach ($car['drivers'] as $driver) {
                if ($driver['steamId'] !== null && ! isset($seen[$driver['steamId']])) {
                    $seen[$driver['steamId']] = new SeenDriver($driver['steamId'], $driver['name'], $startedAt, $endedAt);
                }
            }
        }

        return array_values($seen);
    }

    /**
     * @param  array<string, mixed>  $document
     * @return list<mixed>
     */
    private function leaderboard(array $document): array
    {
        $result = $document['sessionResult'] ?? null;

        return is_array($result) ? array_values((array) ($result['leaderBoardLines'] ?? [])) : [];
    }

    /**
     * @param  array<mixed>  $person
     * @return array{steamId: string|null, name: string|null}
     */
    private function person(array $person): array
    {
        $playerId = $person['playerId'] ?? null;
        $steamId = is_string($playerId) && preg_match('/^S?(\d{5,20})$/', $playerId, $matches) === 1 ? $matches[1] : null;
        $name = trim(trim((string) ($person['firstName'] ?? '')).' '.trim((string) ($person['lastName'] ?? '')));

        if ($name === '') {
            $name = trim((string) ($person['shortName'] ?? ''));
        }

        return ['steamId' => $steamId, 'name' => $name === '' ? null : $name];
    }

    private function time(mixed $ms): ?int
    {
        return is_int($ms) && $ms > 0 && $ms < self::NO_TIME ? $ms : null;
    }
}
