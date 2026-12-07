<?php

declare(strict_types=1);

namespace App\Actions\Servers;

use App\Enums\AccSessionType;
use App\Enums\WeatherType;
use App\Integration\Server\Data\AccConfig;
use App\Integration\Server\Data\AccSession;
use App\Models\Server;
use App\Models\Week;
use App\Support\IngameName;
use App\Support\ScheduleWindow;

class BuildAccConfigPlan
{
    public const int AMBIENT_TEMP = 22;

    public const int PRE_RACE_WAITING_TIME_SECONDS = 80;

    public const int SESSION_OVER_TIME_SECONDS = 180;

    private const array DAY_OF_WEEKEND = ['P' => 1, 'Q' => 2, 'R' => 3];

    public function __construct(private readonly IngameName $ingameName) {}

    public function handle(Server $server, ?Week $week, ScheduleWindow $window): ?AccConfig
    {
        if ($week === null || $week->track === null || $week->category === null) {
            return null;
        }

        $sessions = $this->sessions($window);

        if ($sessions === []) {
            return null;
        }

        [$cloudLevel, $rain] = $this->weather($window->weather);

        return new AccConfig(
            $this->ingameName->for($server, $week),
            '',
            $week->track->token,
            $week->category->value,
            min($week->max_players ?? $server->max_players, $server->capacityFor($week->track)),
            self::AMBIENT_TEMP,
            $cloudLevel,
            $rain,
            0,
            self::PRE_RACE_WAITING_TIME_SECONDS,
            self::SESSION_OVER_TIME_SECONDS,
            $sessions,
        );
    }

    /**
     * @return list<AccSession>
     */
    private function sessions(ScheduleWindow $window): array
    {
        $minutes = [
            AccSessionType::Practice->value => $window->practiceMinutes,
            AccSessionType::Qualifying->value => $window->qualifyingMinutes,
            AccSessionType::Race->value => $window->raceMinutes,
        ];

        $sessions = [];

        foreach ($minutes as $type => $duration) {
            if ($duration === null || $duration <= 0) {
                continue;
            }

            $sessions[] = new AccSession(AccSessionType::from($type), $duration, $window->startHour, self::DAY_OF_WEEKEND[$type], 1);
        }

        $playable = array_filter($sessions, fn (AccSession $session): bool => $session->sessionType !== AccSessionType::Race);

        // ACC refuses an event with only a race session.
        return $playable === [] ? [] : $sessions;
    }

    /**
     * @return array{0: float, 1: float}
     */
    private function weather(WeatherType $weather): array
    {
        return match ($weather) {
            WeatherType::Clear => [0.0, 0.0],
            WeatherType::ScatteredClouds => [0.2, 0.0],
            WeatherType::BrokenClouds => [0.4, 0.0],
            WeatherType::Overcast => [0.7, 0.0],
            WeatherType::Drizzle => [0.7, 0.15],
            WeatherType::Rain => [0.8, 0.4],
            WeatherType::HeavyRain => [0.9, 0.7],
            WeatherType::Damp => [0.6, 0.05],
        };
    }
}
