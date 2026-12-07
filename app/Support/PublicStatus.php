<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Game;
use App\Enums\ServerSession as EnumsServerSession;
use App\Enums\ServerStatus;
use App\Enums\WeekStatus;
use App\Integration\Server\Log\SessionType;
use App\Models\Driver;
use App\Models\Server;
use App\Models\ServerSession;
use App\Models\Week;
use Carbon\CarbonImmutable;
use LogicException;

final class PublicStatus
{
    public function __construct(
        private readonly WeekCalendar $calendar,
        private readonly ServerSnapshot $snapshots,
        private readonly IngameName $ingameName,
    ) {}

    public function activeServer(Game $game = Game::Evo): ?Server
    {
        return Server::query()->activeOf($game)->first();
    }

    public function currentWeek(?Server $server, CarbonImmutable $now, bool $withCars = false): ?Week
    {
        if ($server === null) {
            return null;
        }

        return $server->weeks()
            ->with($withCars ? ['track', 'cars'] : ['track'])
            ->where('starts_at', $this->calendar->weekStartFor($now))
            ->first();
    }

    public function isConfigured(?Week $week): bool
    {
        return $week !== null && $week->track !== null && $week->status !== WeekStatus::Voting;
    }

    /**
     * @return array<string, mixed>
     */
    public function live(?Server $server, ?Week $week, CarbonImmutable $now): array
    {
        $snapshot = $server === null ? null : $this->snapshots->read($server);
        $status = $server === null ? ServerStatus::Unavailable : $this->snapshots->statusAt($snapshot, $now);
        $configured = $this->isConfigured($week);
        $maxPlayers = $server === null ? null : ($week->max_players ?? $server->capacityFor($week?->track));

        return [
            'status' => $status->value,
            'players' => $status === ServerStatus::Online ? $snapshot['players'] : null,
            'maxPlayers' => $maxPlayers,
            'track' => $configured ? $week->track->display : null,
            'session' => $configured ? $this->sessionNow($server, $status, $now, $snapshot) : null,
            'ingameName' => $server === null ? null : $this->ingameName->for($server, $week?->loadMissing('cars')),
            'serverNow' => $this->calendar->iso($now),
            'fetchedAt' => $snapshot === null ? null : $this->calendar->iso(CarbonImmutable::parse($snapshot['fetched_at'])),
            ...($server?->game === Game::Acc ? ['drivers' => $status === ServerStatus::Online ? $this->liveDrivers($snapshot['drivers'] ?? []) : []] : []),
        ];
    }

    /**
     * @param  list<array{name: string, car: string, number: int|null, laps: int, last_lap_ms: int|null, best_lap_ms: int|null}>  $drivers
     * @return list<array{name: string, hidden: bool, car: string, number: int|null, laps: int, lastLapMs: int|null, bestLapMs: int|null}>
     */
    private function liveDrivers(array $drivers): array
    {
        $names = array_column($drivers, 'name');

        $hiddenNames = Driver::query()
            ->leftJoin('users', 'users.id', '=', 'drivers.user_id')
            ->whereIn('drivers.last_name', $names)
            ->where(fn ($query) => $query->where('drivers.hidden', true)->orWhere('users.show_in_rankings', false))
            ->pluck('drivers.last_name')
            ->all();

        return array_map(function (array $driver) use ($hiddenNames): array {
            $hidden = in_array($driver['name'], $hiddenNames, true);

            return [
                'name' => $hidden ? __('lb.hidden') : $driver['name'],
                'hidden' => $hidden,
                'car' => $driver['car'],
                'number' => $driver['number'],
                'laps' => $driver['laps'],
                'lastLapMs' => $driver['last_lap_ms'],
                'bestLapMs' => $driver['best_lap_ms'],
            ];
        }, $drivers);
    }

    /**
     * @param  array{running: bool, players: int, fetched_at: string, reachable: bool, state: string|null, drivers: list<array{name: string, car: string, number: int|null, laps: int, last_lap_ms: int|null, best_lap_ms: int|null}>, session: string|null}|null  $snapshot
     */
    private function sessionNow(?Server $server, ServerStatus $status, CarbonImmutable $now, ?array $snapshot): ?string
    {
        if ($server !== null && $status === ServerStatus::Online) {
            $liveSession = $server->game === Game::Acc ? SessionType::tryFrom($snapshot['session'] ?? '') : null;

            if ($liveSession !== null) {
                return $this->sessionValue($liveSession);
            }

            $open = ServerSession::query()
                ->where('server_id', $server->id)
                ->whereNull('ended_at')
                ->orderByDesc('started_at')
                ->orderByDesc('id')
                ->first();

            if ($open !== null) {
                return $this->sessionValue($open->type);
            }
        }

        try {
            $window = $this->calendar->scheduleWindowAt($server, $now);
        } catch (LogicException) {
            return null;
        }

        if ($window === null) {
            return null;
        }

        return $window->isRaceWeekend() ? null : EnumsServerSession::Practice->value;
    }

    private function sessionValue(SessionType $type): string
    {
        return match ($type) {
            SessionType::Practice => EnumsServerSession::Practice->value,
            SessionType::Qualifying => EnumsServerSession::Qualifying->value,
            SessionType::Race => EnumsServerSession::Race->value,
        };
    }
}
