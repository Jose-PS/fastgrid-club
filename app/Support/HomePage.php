<?php

declare(strict_types=1);

namespace App\Support;

use App\Actions\Donations\DonationPayload;
use App\Enums\Game;
use App\Models\User;
use App\Models\Week;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class HomePage
{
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
     * @return list<array{position: int, driver: string, hidden: bool, isYou: bool, car: string, lapMs: int}>
     */
    private function topLaps(Game $game, Week $week, ?User $viewer): array
    {
        $category = $game === Game::Acc ? $week->category?->value : null;

        if ($game === Game::Acc && $category === null) {
            return [];
        }

        $laps = $this->homeStats->bestLaps($week->track->id, null, $viewer, 1, $game, $category);

        if ($laps['selected']['trackId'] !== $week->track->id) {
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
