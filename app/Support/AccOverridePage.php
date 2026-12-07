<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\AccCarClass;
use App\Enums\Game;
use App\Integration\Server\AccServerDriver;
use App\Integration\Server\Data\AccConfig;
use App\Integration\Server\ServerDriverManager;
use App\Models\Server;
use App\Models\ServerOverride;
use App\Models\Track;
use Carbon\CarbonImmutable;
use Throwable;

final class AccOverridePage
{
    public function __construct(
        private readonly ServerDriverManager $drivers,
        private readonly AccServerStatus $status,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function props(Server $server): array
    {
        $driver = $this->driver($server);
        $failed = false;
        $config = null;
        $groups = $this->defaultGroups();

        try {
            $config = $driver?->accConfig();
            $groups = $this->groupsFrom($driver) ?? $groups;
        } catch (Throwable) {
            $failed = true;
        }

        $tracks = $this->tracks();

        return [
            'server' => $this->status->handle($server),
            'form' => $this->form($server, $config, $tracks),
            'configError' => $driver === null || $failed ? __('admin.accOverride.agentUnavailable') : null,
            'override' => $this->activeOverride($server),
            'planningPaused' => $server->planning_paused,
            'options' => ['tracks' => $tracks, 'groups' => $groups],
        ];
    }

    /**
     * @return array{id: int, created_by: string|null, created_at: string|null, until: string|null}|null
     */
    private function activeOverride(Server $server): ?array
    {
        $override = ServerOverride::query()
            ->where('server_id', $server->id)
            ->active(CarbonImmutable::now())
            ->with('creator:id,name')
            ->orderByDesc('id')
            ->first();

        if ($override === null) {
            return null;
        }

        return [
            'id' => $override->id,
            'created_by' => $override->creator?->name,
            'created_at' => $override->created_at?->toIso8601String(),
            'until' => $override->until?->toIso8601String(),
        ];
    }

    private function driver(Server $server): ?AccServerDriver
    {
        try {
            $driver = $this->drivers->for($server);
        } catch (Throwable) {
            return null;
        }

        return $driver instanceof AccServerDriver ? $driver : null;
    }

    /**
     * @return list<array{id: string, dlc: bool}>|null
     */
    private function groupsFrom(?AccServerDriver $driver): ?array
    {
        try {
            $catalog = $driver?->accCatalog();
        } catch (Throwable) {
            return null;
        }

        if ($catalog === null) {
            return null;
        }

        $dlc = [];

        foreach ($catalog->carGroups as $group) {
            $dlc[$group->id] = $group->isDlc;
        }

        return array_map(fn (AccCarClass $class): array => ['id' => $class->value, 'dlc' => $dlc[$class->value] ?? false], AccCarClass::cases());
    }

    /**
     * @return list<array{id: string, dlc: bool}>
     */
    private function defaultGroups(): array
    {
        return array_map(fn (AccCarClass $class): array => ['id' => $class->value, 'dlc' => false], AccCarClass::cases());
    }

    /**
     * @return list<array{token: string, display: string, is_dlc: bool}>
     */
    private function tracks(): array
    {
        return array_values(Track::query()->ofGame(Game::Acc)->where('active', true)->orderBy('display')->orderBy('id')->get()
            ->map(fn (Track $track): array => ['token' => $track->token, 'display' => $track->display, 'is_dlc' => $track->is_dlc])
            ->all());
    }

    /**
     * @param  list<array{token: string, display: string, is_dlc: bool}>  $tracks
     * @return array<string, mixed>
     */
    private function form(Server $server, ?AccConfig $config, array $tracks): array
    {
        if ($config === null) {
            return [
                'server_name' => $server->name,
                'password' => '',
                'clear_password' => false,
                'password_set' => false,
                'track' => $tracks[0]['token'] ?? '',
                'car_group' => AccCarClass::Gt3->value,
                'max_car_slots' => $server->max_players,
                'ambient_temp' => 22,
                'cloud_level' => 0.1,
                'rain' => 0,
                'weather_randomness' => 1,
                'pre_race_waiting_time_seconds' => 80,
                'session_over_time_seconds' => 180,
                'sessions' => [
                    ['hour_of_day' => 10, 'day_of_weekend' => 1, 'time_multiplier' => 1, 'session_type' => 'P', 'session_duration_minutes' => 10],
                    ['hour_of_day' => 12, 'day_of_weekend' => 2, 'time_multiplier' => 1, 'session_type' => 'Q', 'session_duration_minutes' => 10],
                    ['hour_of_day' => 14, 'day_of_weekend' => 3, 'time_multiplier' => 1, 'session_type' => 'R', 'session_duration_minutes' => 20],
                ],
            ];
        }

        return [
            'server_name' => $config->serverName,
            'password' => '',
            'clear_password' => false,
            'password_set' => $config->password !== '',
            'track' => $config->track,
            'car_group' => $config->carGroup,
            'max_car_slots' => $config->maxCarSlots,
            'ambient_temp' => $config->ambientTemp,
            'cloud_level' => $config->cloudLevel,
            'rain' => $config->rain,
            'weather_randomness' => $config->weatherRandomness,
            'pre_race_waiting_time_seconds' => $config->preRaceWaitingTimeSeconds,
            'session_over_time_seconds' => $config->sessionOverTimeSeconds,
            'sessions' => array_map(fn ($session): array => [
                'hour_of_day' => $session->hourOfDay,
                'day_of_weekend' => $session->dayOfWeekend,
                'time_multiplier' => $session->timeMultiplier,
                'session_type' => $session->sessionType->value,
                'session_duration_minutes' => $session->sessionDurationMinutes,
            ], $config->sessions),
        ];
    }
}
