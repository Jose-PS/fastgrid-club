<?php

declare(strict_types=1);

namespace App\Integration\Server\Log;

use Carbon\CarbonImmutable;

final class LogProcessorState
{
    private const FORMAT = 'Y-m-d H:i:s.v';

    /**
     * @param  array<string, array{steam_id: string, name: ?string, runtime_name: ?string}>  $cars
     * @param  array<string, int>  $lapNumbers
     * @param  array{type: string, started_at: string, hash: string}|null  $session
     * @param  array<string, string>  $teleports
     * @param  array<string, string>  $connections  SteamID by carId of every connection already counted as a join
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
        ];
    }
}
