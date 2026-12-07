<?php

declare(strict_types=1);

namespace App\Support;

use App\Actions\Donations\DonationPayload;
use App\Enums\Game;
use App\Models\User;
use App\Models\Week;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;

class HomePage
{
    public const HOME_BEST_LAPS_PER_PAGE = 15;

    public function __construct(
        private readonly HomeStats $homeStats,
        private readonly WeekCalendar $calendar,
        private readonly PublicStatus $publicStatus,
        private readonly TrackSvg $trackSvg,
        private readonly DonationPayload $donationPayload,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function props(Game $game, Request $request): array
    {
        $now = CarbonImmutable::now();
        $weekStart = $this->calendar->weekStartFor($now);
        $server = $this->publicStatus->activeServer($game);
        $week = $this->publicStatus->currentWeek($server, $now, withCars: true);
        $configured = $this->publicStatus->isConfigured($week);
        $nextRaceStart = $this->calendar->nextRaceWindowStart($server, $now);
        $raceInProgress = $this->calendar->scheduleWindowAt($server, $now)?->isRaceWeekend() === true;
        $donation = $this->donationPayload->get();
        $viewer = $request->user();

        return [
            'serverNow' => $this->calendar->iso($now),
            'status' => $this->publicStatus->live($server, $week, $now),
            'donation' => $donation['visible'] ? $donation : null,
            'bestLaps' => fn () => $this->homeStats->bestLaps(
                $this->optionalInteger($request, 'lb_track'),
                $this->optionalInteger($request, 'lb_car'),
                $viewer,
                max(1, $request->integer('lb_page', 1)),
                $game,
                $request->string('lb_category')->toString() ?: null,
            ),
            'lastRaceDay' => fn () => $this->homeStats->lastRaceDay(
                $this->optionalInteger($request, 'res_heat'),
                $viewer,
                max(1, $request->integer('res_page', 1)),
                $game,
            ),
            'trackSvg' => $configured ? $this->trackSvg->forTrack($week->track) : null,
            'week' => [
                'startsAt' => $this->calendar->iso($weekStart),
                'endsAt' => $this->calendar->iso($this->calendar->nextWeekStart($weekStart)),
                'zone' => $weekStart->setTimezone($this->calendar->timezone())->format('T'),
                'days' => $this->calendar->scheduleDays($server, $weekStart, $now),
                'configuration' => $configured ? $this->configuration($week) : null,
                'raceInProgress' => $raceInProgress,
                'nextRaceStart' => $nextRaceStart === null ? null : $this->calendar->iso($nextRaceStart),
            ],
        ];
    }

    /**
     * @return array{game: string, status: array<string, mixed>, trackSvg: array<string, mixed>|null, week: array{configuration: array<string, mixed>|null, nextRaceStart: string|null}, topLaps: list<array{position: int, driver: string, hidden: bool, isYou: bool, car: string, lapMs: int}>}|null
     */
    public function summary(Game $game, Request $request): ?array
    {
        $server = $this->publicStatus->activeServer($game);

        if ($server === null) {
            return null;
        }

        $now = CarbonImmutable::now();
        $week = $this->publicStatus->currentWeek($server, $now, withCars: true);
        $configured = $this->publicStatus->isConfigured($week);
        $nextRaceStart = $this->calendar->nextRaceWindowStart($server, $now);

        return [
            'game' => $game->value,
            'status' => $this->publicStatus->live($server, $week, $now),
            'trackSvg' => $configured ? $this->trackSvg->forTrack($week->track) : null,
            'week' => [
                'configuration' => $configured ? $this->configuration($week) : null,
                'nextRaceStart' => $nextRaceStart === null ? null : $this->calendar->iso($nextRaceStart),
            ],
            'topLaps' => $configured ? $this->topLaps($game, $week, $request->user()) : [],
        ];
    }

    /**
     * @param  list<Game>  $games
     * @return array<string, Closure(): array<string, mixed>>
     */
    public function bestLapsTables(array $games, Request $request): array
    {
        $viewer = $request->user();
        $tables = [];

        foreach ($games as $game) {
            $prefix = self::bestLapsPrefix($game);
            $pageName = $prefix.'_page';

            $tables[self::bestLapsProp($game)] = fn (): array => $this->homeStats->bestLaps(
                $this->optionalInteger($request, $prefix.'_track'),
                $this->optionalInteger($request, $prefix.'_car'),
                $viewer,
                max(1, $request->integer($pageName, 1)),
                $game,
                $request->string($prefix.'_category')->toString() ?: null,
                self::HOME_BEST_LAPS_PER_PAGE,
                $pageName,
            );
        }

        return $tables;
    }

    public static function bestLapsProp(Game $game): string
    {
        return 'bestLaps'.ucfirst($game->value);
    }

    public static function bestLapsPrefix(Game $game): string
    {
        return $game->value.'_lb';
    }

    /**
     * @return list<array{position: int, driver: string, hidden: bool, isYou: bool, car: string, lapMs: int}>
     */
    private function topLaps(Game $game, Week $week, ?User $viewer): array
    {
        $category = $game === Game::Acc ? $week->category?->value : null;

        if ($game === Game::Acc && $category === null) {
            return [];
        }

        $circuitId = $week->track->paired_track_id ?? $week->track->id;
        $laps = $this->homeStats->bestLaps($circuitId, null, $viewer, 1, $game, $category);

        if ($laps['selected']['trackId'] !== $circuitId) {
            return [];
        }

        return array_map(
            static fn (array $row): array => [
                'position' => $row['position'],
                'driver' => $row['driver'],
                'hidden' => $row['hidden'],
                'isYou' => $row['isYou'],
                'car' => $row['car'],
                'lapMs' => $row['lapMs'],
            ],
            array_slice($laps['rows'], 0, 3),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function configuration(Week $week): array
    {
        return [
            'track' => $week->track->display,
            'lengthM' => $week->track->length_m,
            'cars' => $week->cars->sortBy([['display_name', 'asc'], ['id', 'asc']])->pluck('display_name')->values()->all(),
            ...($week->category === null ? [] : ['category' => $week->category->value]),
        ];
    }

    private function optionalInteger(Request $request, string $key): ?int
    {
        $value = $request->integer($key);

        return $value > 0 ? $value : null;
    }
}
