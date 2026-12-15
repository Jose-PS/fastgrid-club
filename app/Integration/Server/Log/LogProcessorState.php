<?php

declare(strict_types=1);

namespace App\Integration\Server\Log;

use Carbon\CarbonImmutable;

final class LogProcessorState
{
    private const FORMAT = 'Y-m-d H:i:s.v';

    /**
     * @param  array<string, array{steam_id: string, name: ?string, runtime_name: ?string, observed_name?: ?string, car_model?: ?string, car_brand?: ?string}>  $cars
     * @param  array<string, int>  $lapNumbers
     * @param  array{type: string, started_at: string, hash: string}|null  $session
     * @param  array<string, string>  $teleports
     * @param  array<string, string>  $connections  SteamID by carId of every connection already counted as a join
     * @param  array<string, string>  $greeted  SteamID by carId of every connection already welcomed
     * @param  list<array{car_id: string, lap_ms: int, at: int, hash: string}>  $pendingLaps  log laps waiting for the observer
     * @param  list<array{car_id: string, lap_ms: int, at: int, valid: bool, car_model: ?string, car_brand: ?string}>  $observedLaps  observer laps waiting for the log
     * @param  array{session: ?string, track: ?string}|null  $observedSession
     */
    public function __construct(
        public array $cars = [],
        public array $lapNumbers = [],
        public ?array $session = null,
        public ?string $phase = null,
        public ?CarbonImmutable $lastAt = null,
        public bool $restartPending = false,
        public array $teleports = [],
        public array $connections = [],
        public array $greeted = [],
        public array $pendingLaps = [],
        public array $observedLaps = [],
        public ?array $observedSession = null,
        public bool $observerConnected = false,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $lastAt = isset($data['last_at']) && is_string($data['last_at'])
            ? CarbonImmutable::createFromFormat(self::FORMAT, $data['last_at'], 'UTC')
            : null;

        $cars = (array) ($data['cars'] ?? []);

        // States saved before joins were tracked have no connections: their cars are already on the server.
        $connections = $data['connections'] ?? array_map(
            static fn (array $car): string => $car['steam_id'],
            array_filter($cars, static fn (array $car): bool => $car['runtime_name'] !== null),
        );

        $session = $data['session'] ?? null;
        $validSession = is_array($session)
            && is_string($session['type'] ?? null)
            && is_string($session['started_at'] ?? null)
            && is_string($session['hash'] ?? null);

        return new self(
            cars: $cars,
            lapNumbers: array_map('intval', (array) ($data['lap_numbers'] ?? [])),
            session: $validSession ? ['type' => $session['type'], 'started_at' => $session['started_at'], 'hash' => $session['hash']] : null,
            phase: isset($data['phase']) ? (string) $data['phase'] : null,
            lastAt: $lastAt ?: null,
            restartPending: (bool) ($data['restart_pending'] ?? false),
            teleports: array_filter((array) ($data['teleports'] ?? []), 'is_string'),
            connections: array_filter((array) $connections, 'is_string'),
            greeted: array_filter((array) ($data['greeted'] ?? []), 'is_string'),
            pendingLaps: array_values((array) ($data['pending_laps'] ?? [])),
            observedLaps: array_values((array) ($data['observed_laps'] ?? [])),
            observedSession: $data['observed_session'] ?? null,
            observerConnected: (bool) ($data['observer_connected'] ?? false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'cars' => $this->cars,
            'lap_numbers' => $this->lapNumbers,
            'session' => $this->session,
            'phase' => $this->phase,
            'last_at' => $this->lastAt?->setTimezone('UTC')->format(self::FORMAT),
            'restart_pending' => $this->restartPending,
            'teleports' => $this->teleports,
            'connections' => $this->connections,
            'greeted' => $this->greeted,
            'pending_laps' => $this->pendingLaps,
            'observed_laps' => $this->observedLaps,
            'observed_session' => $this->observedSession,
            'observer_connected' => $this->observerConnected,
        ];
    }
}
