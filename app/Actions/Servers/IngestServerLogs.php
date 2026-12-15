<?php

declare(strict_types=1);

namespace App\Actions\Servers;

use App\Actions\Alerts\CloseAlert;
use App\Actions\Alerts\OpenAlert;
use App\Actions\Integration\RecordIntegrationFailure;
use App\Actions\Integration\RecordIntegrationSuccess;
use App\Actions\Stats\RecordBestLaps;
use App\Actions\Stats\ResultsSource;
use App\Enums\AlertType;
use App\Enums\Game;
use App\Enums\IntegrationEventType;
use App\Enums\TrackMode;
use App\Integration\Server\Data\LogEvent;
use App\Integration\Server\Log\Data\DriverJoined;
use App\Integration\Server\Log\Data\LapCorrection;
use App\Integration\Server\Log\Data\LogMetrics;
use App\Integration\Server\Log\Data\LogProcessingResult;
use App\Integration\Server\Log\LogProcessor;
use App\Integration\Server\Log\SessionType;
use App\Integration\Server\ServerCircuitBreaker;
use App\Integration\Server\ServerDriverException;
use App\Integration\Server\ServerDriverManager;
use App\Jobs\SendWelcomeMessage;
use App\Models\Car;
use App\Models\Lap;
use App\Models\LogCursor;
use App\Models\Server;
use App\Models\ServerSession;
use App\Models\Week;
use App\Support\ChatBot;
use App\Support\WeekCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;
use Throwable;

class IngestServerLogs
{
    public const PAGE_SIZE = 1000;

    public const MAX_PAGES = 20;

    public const SLOW_INTERVAL_SECONDS = 5;

    public const GAP_ALERT_HOURS = 24;

    private const LOCK_SECONDS = 120;

    private const INSERT_CHUNK = 500;

    private const UNEXPECTED_FAILURE = 'unexpected error while ingesting the server log';

    public function __construct(
        private readonly ServerDriverManager $drivers,
        private readonly ServerCircuitBreaker $breaker,
        private readonly RecordIntegrationFailure $recordFailure,
        private readonly RecordIntegrationSuccess $recordSuccess,
        private readonly RecordBestLaps $recordBestLaps,
        private readonly ResultsSource $results,
        private readonly WeekCalendar $calendar,
        private readonly OpenAlert $openAlert,
        private readonly CloseAlert $closeAlert,
        private readonly RecordDrivers $recordDrivers,
        private readonly IngestAccResults $accResults,
        private readonly ChatBot $chatBot,
        private readonly WelcomeDriver $welcome,
        private readonly ResolveObservedCar $observedCar,
    ) {}

    public static function lastAttemptKey(Server $server): string
    {
        return "server:{$server->id}:ingest:last_attempt_at";
    }

    public static function metricsKey(Server $server): string
    {
        return "server:{$server->id}:ingest:metrics";
    }

    public function handle(Server $server, ?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        if ($this->shouldSkip($server, $now)) {
            return false;
        }

        $lock = Cache::lock("server:{$server->id}:ingest", self::LOCK_SECONDS);

        if (! $lock->get()) {
            return false;
        }

        try {
            Cache::forever(self::lastAttemptKey($server), $now->getTimestamp());

            $this->ingest($server, $now);
        } catch (ServerDriverException $exception) {
            $this->recordFailure->handle($server, IntegrationEventType::IngestFailed, $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);
            $this->recordFailure->handle($server, IntegrationEventType::IngestFailed, self::UNEXPECTED_FAILURE);
        } finally {
            $lock->release();
        }

        return true;
    }

    /**
     * @return array{lines: int, laps: int}
     */
    public function backfill(Server $server, CarbonImmutable $since): array
    {
        $lock = Cache::lock("server:{$server->id}:ingest", self::LOCK_SECONDS);

        if (! $lock->get()) {
            throw new RuntimeException('the ingest lock is held by another process');
        }

        try {
            $driver = $this->drivers->for($server);
            $threshold = $since->utc()->format('Y-m-d H:i:s.v');
            $selected = [];
            $started = false;
            $afterId = 0;

            do {
                $page = $driver->logEvents($afterId, self::PAGE_SIZE);

                foreach ($page->events as $event) {
                    if (! $started && $this->isAtOrAfter($server, $event->line, $since, $threshold)) {
                        $started = true;
                    }

                    if ($started) {
                        $selected[] = $event->line;
                    }

                    $afterId = max($afterId, $event->id);
                }
            } while (count($page->events) >= self::PAGE_SIZE);

            $before = Lap::query()->where('server_id', $server->id)->count();

            DB::transaction(function () use ($server, $selected): void {
                $this->ingestPage($server, $selected, []);
            });

            return [
                'lines' => count($selected),
                'laps' => Lap::query()->where('server_id', $server->id)->count() - $before,
            ];
        } finally {
            $lock->release();
        }
    }

    private function isAtOrAfter(Server $server, string $line, CarbonImmutable $since, string $threshold): bool
    {
        if ($server->game === Game::Acc) {
            return $this->accResults->endedAt($line)?->greaterThanOrEqualTo($since) ?? false;
        }

        return preg_match('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{3})\]/', $line, $matches) === 1 && $matches[1] >= $threshold;
    }

    private function ingest(Server $server, CarbonImmutable $now): void
    {
        $driver = $this->drivers->for($server);
        $cursor = LogCursor::query()->where('server_id', $server->id)->first();
        $lastEventId = $cursor?->last_event_id;
        $afterId = $lastEventId ?? 0;
        $state = $cursor === null || $lastEventId === null ? [] : $cursor->processor_state;

        $gap = false;
        $pages = 0;
        $totals = ['lines' => 0, 'laps' => 0, 'laps_discarded' => 0, 'laps_rejected' => 0, 'restarts' => 0, 'players' => null];

        while ($pages < self::MAX_PAGES) {
            $page = $driver->logEvents($afterId, self::PAGE_SIZE);

            if ($page->events === []) {
                break;
            }

            $newLastId = $page->events[array_key_last($page->events)]->id;

            if ($newLastId <= $afterId) {
                break;
            }

            if ($pages === 0 && $lastEventId !== null && ($page->firstId ?? $page->events[0]->id) > $lastEventId + 1) {
                $gap = true;
            }

            $lines = array_map(static fn (LogEvent $event): string => $event->line, $page->events);

            $metrics = DB::transaction(function () use ($server, $cursor, $lines, $state, $newLastId, $now, $gap, &$newState, &$joins): LogMetrics {
                ['metrics' => $metrics, 'state' => $newState, 'joins' => $joins] = $this->ingestPage($server, $lines, $state);

                LogCursor::query()->updateOrCreate(['server_id' => $server->id], [
                    'window_hashes' => [],
                    'last_event_id' => $newLastId,
                    'processor_state' => $newState,
                    'last_read_at' => $now,
                    'last_gap_at' => $gap ? $now : $cursor?->last_gap_at,
                ]);

                return $metrics;
            });

            $this->welcomeDrivers($server, $joins, $now);

            $state = $newState;
            $afterId = $newLastId;
            $pages++;

            $totals['lines'] += $metrics->lines;
            $totals['laps'] += $metrics->laps;
            $totals['laps_discarded'] += $metrics->lapsDiscarded;
            $totals['laps_rejected'] += $metrics->lapsRejected;
            $totals['restarts'] += $metrics->restarts;
            $totals['players'] = $metrics->playersCount;

            if (count($page->events) < self::PAGE_SIZE) {
                break;
            }
        }

        if ($pages === 0) {
            $this->recordSuccess->handle($server, IntegrationEventType::IngestFailed);

            return;
        }

        Cache::forever(self::metricsKey($server), ['at' => $now->toIso8601String(), ...$totals]);

        if ($gap) {
            $this->openAlert->handle(
                AlertType::LogGap,
                'admin.alerts.logGap',
                ['server' => $server->name],
                $server,
                $server->id,
            );
            $this->recordFailure->handle(
                $server,
                IntegrationEventType::LogGap,
                'log gap: the panel log starts after the last processed event; processed '.$totals['lines'].' lines in full',
            );
        } else {
            $this->recordSuccess->handle($server, IntegrationEventType::LogGap);

            if ($cursor?->last_gap_at !== null && $cursor->last_gap_at->lessThanOrEqualTo($now->subHours(self::GAP_ALERT_HOURS))) {
                $this->closeAlert->forSubject(AlertType::LogGap, $server);
            }
        }

        $this->recordSuccess->handle($server, IntegrationEventType::IngestFailed);
    }

    /**
     * @param  list<string>  $lines
     * @param  array<string, mixed>  $state
     * @return array{metrics: LogMetrics, state: array<string, mixed>, joins: list<DriverJoined>}
     */
    private function ingestPage(Server $server, array $lines, array $state): array
    {
        return match ($server->game) {
            Game::Evo => $this->ingestEvoPage($server, $lines, $state),
            Game::Acc => ['metrics' => $this->accResults->handle($server, $lines), 'state' => [], 'joins' => []],
        };
    }

    /**
     * @param  list<string>  $lines
     * @param  array<string, mixed>  $state
     * @return array{metrics: LogMetrics, state: array<string, mixed>, joins: list<DriverJoined>}
     */
    private function ingestEvoPage(Server $server, array $lines, array $state): array
    {
        $processor = new LogProcessor;

        if ($state !== []) {
            $processor->importState($state);
        }

        $result = $processor->process($lines)->withoutDriver($this->chatBot->steamId());

        $this->persist($server, $result);

        return ['metrics' => $result->metrics, 'state' => $processor->exportState(), 'joins' => $result->joins];
    }

    /**
     * @param  list<DriverJoined>  $joins
     */
    private function welcomeDrivers(Server $server, array $joins, CarbonImmutable $now): void
    {
        foreach ($joins as $join) {
            if (! $this->welcome->accepts($server, $join->steamId, $join->joinedAt, $now)) {
                continue;
            }

            try {
                $car = $this->observedCar->handle(null, $join->carModel, $join->carBrand);

                SendWelcomeMessage::dispatch($server->id, $join->steamId, $car->runtime_name ?? $join->carRuntimeName, $join->joinedAt);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    private function persist(Server $server, LogProcessingResult $result): void
    {
        $weeks = $this->weeksFor($server, $result);

        ['map' => $sessions, 'closedRaces' => $closedRaces] = $this->persistSessions($server, $result, $weeks);
        $driverIds = $this->persistDrivers($result);

        $carIds = Car::query()
            ->whereIn('runtime_name', array_values(array_unique(array_filter(array_map(
                static fn ($lap): ?string => $lap->carRuntimeName,
                $result->laps,
            )))))
            ->pluck('id', 'runtime_name');

        $rows = [];
        $countable = [];
        $observedCarIds = [];

        foreach ($result->laps as $lap) {
            $session = $lap->sessionKey === null ? null : ($sessions[$lap->sessionKey] ?? null);
            $week = $this->weekAt($weeks, $lap->recordedAt);
            $carId = $this->observedCarId($observedCarIds, $week, $lap->carModel, $lap->carBrand);

            $rows[] = [
                'server_id' => $server->id,
                'server_session_id' => $session['id'] ?? null,
                'driver_id' => $driverIds[$lap->steamId],
                'car_id' => $carId ?? ($lap->carRuntimeName === null ? null : ($carIds[$lap->carRuntimeName] ?? null)),
                'track_id' => $this->circuitFor($week, $session['type'] ?? null),
                'lap_ms' => $lap->lapMs,
                'lap_number' => $lap->lapNumber === null ? null : $lap->lapNumber + 1,
                'is_valid' => $lap->isValid,
                'recorded_at' => $this->format($lap->recordedAt),
                'source_hash' => $lap->sourceHash,
            ];
        }

        foreach ($rows as $row) {
            if ($row['track_id'] !== null && $row['car_id'] !== null && $row['is_valid'] !== false) {
                $countable[] = $row['source_hash'];
            }
        }

        foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
            Lap::query()->insertOrIgnore($chunk);
        }

        foreach (array_chunk($countable, self::INSERT_CHUNK) as $hashes) {
            $this->recordBestLaps->handle(
                Lap::query()->where('server_id', $server->id)->whereIn('source_hash', $hashes)->get(),
            );
        }

        $correctedRaces = $this->applyCorrections($server, $result->corrections, $weeks, $observedCarIds);

        foreach (array_unique([...$closedRaces, ...$correctedRaces]) as $sessionId) {
            $this->results->rebuild(ServerSession::query()->findOrFail($sessionId));
        }
    }

    /**
     * @param  array<string, int|null>  $known  car id by week and car name
     */
    private function observedCarId(array &$known, ?Week $week, ?string $model, ?string $brand): ?int
    {
        $key = "{$week?->id}|{$brand}|{$model}";

        if (! array_key_exists($key, $known)) {
            $known[$key] = $this->observedCar->handle($week, $model, $brand)?->id;
        }

        return $known[$key];
    }

    /**
     * @param  list<LapCorrection>  $corrections
     * @param  Collection<int, Week>  $weeks
     * @param  array<string, int|null>  $observedCarIds
     * @return list<int> finished races whose results are stale
     */
    private function applyCorrections(Server $server, array $corrections, Collection $weeks, array &$observedCarIds): array
    {
        $races = [];

        foreach ($corrections as $correction) {
            $lap = Lap::query()->where('server_id', $server->id)->where('source_hash', $correction->sourceHash)->first();

            if ($lap === null) {
                continue;
            }

            $week = $this->weekAt($weeks, $correction->recordedAt);
            $lap->car_id = $this->observedCarId($observedCarIds, $week, $correction->carModel, $correction->carBrand) ?? $lap->car_id;

            if (! $correction->isValid) {
                $lap->is_valid = false;
            }

            if (! $lap->isDirty()) {
                continue;
            }

            $lap->save();
            $this->recordBestLaps->correct($lap);

            if ($lap->session?->type === SessionType::Race && $lap->session->ended_at !== null) {
                $races[] = $lap->session->id;
            }
        }

        return $races;
    }

    /**
     * @return Collection<int, Week>
     */
    private function weeksFor(Server $server, LogProcessingResult $result): Collection
    {
        $instants = [];

        foreach ($result->laps as $lap) {
            $instants[] = $lap->recordedAt;
        }

        foreach ($result->corrections as $correction) {
            $instants[] = $correction->recordedAt;
        }

        foreach ($result->sessions as $session) {
            $instants[] = $session->startedAt;
        }

        if ($instants === []) {
            return new Collection;
        }

        $from = min($instants);
        $to = max($instants);

        return Week::query()
            ->where('server_id', $server->id)
            ->where('starts_at', '<=', $to)
            ->where('ends_at', '>', $from)
            ->with(['track.pairedTrack', 'cars'])
            ->get();
    }

    /**
     * @param  Collection<int, Week>  $weeks
     */
    private function weekAt(Collection $weeks, CarbonImmutable $instant): ?Week
    {
        return $weeks->first(
            static fn (Week $week): bool => $week->starts_at <= $instant && $week->ends_at > $instant,
        );
    }

    private function circuitFor(?Week $week, ?SessionType $type): ?int
    {
        $track = $week?->track;

        if ($track === null) {
            return null;
        }

        $wanted = ($type ?? SessionType::Practice) === SessionType::Practice ? TrackMode::Practice : TrackMode::RaceWeekend;

        if ($track->mode === $wanted) {
            return $track->id;
        }

        return $track->pairedTrack?->mode === $wanted ? $track->paired_track_id : null;
    }

    /**
     * @param  Collection<int, Week>  $weeks
     * @return array{map: array<string, array{id: int, type: SessionType}>, closedRaces: list<int>}
     */
    private function persistSessions(Server $server, LogProcessingResult $result, Collection $weeks): array
    {
        $hashes = [];

        foreach ($result->sessions as $session) {
            $hashes[] = $session->sourceLineHash;
        }

        foreach ($result->laps as $lap) {
            if ($lap->sessionKey !== null) {
                $hashes[] = $lap->sessionKey;
            }
        }

        $existing = ServerSession::query()
            ->where('server_id', $server->id)
            ->whereIn('source_line_hash', array_values(array_unique($hashes)))
            ->get()
            ->keyBy('source_line_hash');

        $closedRaces = [];

        foreach ($result->sessions as $logged) {
            $model = $existing->get($logged->sourceLineHash);

            if ($model === null) {
                $week = $this->weekAt($weeks, $logged->startedAt);

                $created = ServerSession::query()->create([
                    'server_id' => $server->id,
                    'type' => $logged->type,
                    'started_at' => $logged->startedAt,
                    'ended_at' => $logged->endedAt,
                    'track_id' => $this->circuitFor($week, $logged->type),
                    'week_id' => $week?->id,
                    'cycle_index' => $this->cycleIndexFor($server, $logged->type, $logged->startedAt),
                    'source_line_hash' => $logged->sourceLineHash,
                ]);

                $existing->put($logged->sourceLineHash, $created);

                if ($logged->endedAt !== null && $logged->type === SessionType::Race) {
                    $closedRaces[] = $created->id;
                }

                continue;
            }

            if ($logged->endedAt !== null && $model->ended_at === null) {
                $model->forceFill(['ended_at' => $logged->endedAt])->save();

                if ($model->type === SessionType::Race) {
                    $closedRaces[] = $model->id;
                }
            }
        }

        $map = [];

        foreach ($existing as $hash => $model) {
            $map[(string) $hash] = ['id' => $model->id, 'type' => $model->type];
        }

        return ['map' => $map, 'closedRaces' => $closedRaces];
    }

    private function cycleIndexFor(Server $server, SessionType $type, CarbonImmutable $startedAt): ?int
    {
        if ($type === SessionType::Practice) {
            return null;
        }

        try {
            $window = $this->calendar->scheduleWindowAt($server, $startedAt);
        } catch (LogicException) {
            return null;
        }

        if ($window === null) {
            return null;
        }

        return ServerSession::query()
            ->where('server_id', $server->id)
            ->where('type', SessionType::Race)
            ->where('started_at', '>=', $window->startsAt)
            ->where('started_at', '<', $startedAt)
            ->count();
    }

    /**
     * @return array<string, int>
     */
    private function persistDrivers(LogProcessingResult $result): array
    {
        $info = [];

        foreach ($result->drivers as $seen) {
            $info[$seen->steamId] = ['name' => $seen->name, 'first' => $seen->firstSeen, 'last' => $seen->lastSeen];
        }

        foreach ($result->laps as $lap) {
            $known = $info[$lap->steamId] ?? null;

            $info[$lap->steamId] = [
                'name' => $known['name'] ?? $lap->driverName,
                'first' => $known === null || $lap->recordedAt < $known['first'] ? $lap->recordedAt : $known['first'],
                'last' => $known === null || $lap->recordedAt > $known['last'] ? $lap->recordedAt : $known['last'],
            ];
        }

        return $this->recordDrivers->handle($info);
    }

    private function format(CarbonImmutable $instant): string
    {
        return $instant->utc()->format('Y-m-d H:i:s.vP');
    }

    private function shouldSkip(Server $server, CarbonImmutable $now): bool
    {
        if (! $this->breaker->isUnreachable($server)) {
            return false;
        }

        $lastAttempt = Cache::get(self::lastAttemptKey($server));

        return is_numeric($lastAttempt) && $now->getTimestamp() - (int) $lastAttempt < self::SLOW_INTERVAL_SECONDS;
    }
}
