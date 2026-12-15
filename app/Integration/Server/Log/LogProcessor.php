<?php

declare(strict_types=1);

namespace App\Integration\Server\Log;

use App\Integration\Server\Log\Data\AttributedLap;
use App\Integration\Server\Log\Data\DriverJoined;
use App\Integration\Server\Log\Data\LapCorrection;
use App\Integration\Server\Log\Data\LoggedSession;
use App\Integration\Server\Log\Data\LogMetrics;
use App\Integration\Server\Log\Data\LogProcessingResult;
use App\Integration\Server\Log\Data\SeenDriver;
use App\Integration\Server\Log\Events\CarConnected;
use App\Integration\Server\Log\Events\CarCreated;
use App\Integration\Server\Log\Events\CarDestroyed;
use App\Integration\Server\Log\Events\DriverNamed;
use App\Integration\Server\Log\Events\LapCompleted;
use App\Integration\Server\Log\Events\LapRejected;
use App\Integration\Server\Log\Events\ObservedCarLocation;
use App\Integration\Server\Log\Events\ObservedDriverJoined;
use App\Integration\Server\Log\Events\ObservedDriverLeft;
use App\Integration\Server\Log\Events\ObservedLap;
use App\Integration\Server\Log\Events\ObservedSession;
use App\Integration\Server\Log\Events\ObserverEvent;
use App\Integration\Server\Log\Events\ObserverStatus;
use App\Integration\Server\Log\Events\PlayersUpdated;
use App\Integration\Server\Log\Events\ServerRestarted;
use App\Integration\Server\Log\Events\SessionCreated;
use App\Integration\Server\Log\Events\SessionPhase;
use App\Integration\Server\Log\Events\SplitCompleted;
use App\Integration\Server\Log\Events\Teleported;
use Carbon\CarbonImmutable;

final class LogProcessor
{
    private const LAP_MATCH_WINDOW_MS = 60_000;

    private const LAP_MATCH_TOLERANCE_MS = 1;

    private LogProcessorState $state;

    /** @var list<AttributedLap> */
    private array $laps = [];

    /** @var array<string, LoggedSession> */
    private array $sessions = [];

    /** @var array<string, array{name: ?string, first: CarbonImmutable, last: CarbonImmutable}> */
    private array $drivers = [];

    /** @var list<DriverJoined> */
    private array $joins = [];

    /** @var list<LapCorrection> */
    private array $corrections = [];

    private int $lines = 0;

    private int $lapsDiscarded = 0;

    private int $lapsRejected = 0;

    private int $restarts = 0;

    private ?int $playersCount = null;

    public function __construct(private readonly LogLineParser $parser = new LogLineParser, ?LogProcessorState $state = null)
    {
        $this->state = $state ?? new LogProcessorState;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public function importState(array $state): void
    {
        $this->state = LogProcessorState::fromArray($state);
    }

    /**
     * @return array<string, mixed>
     */
    public function exportState(): array
    {
        return $this->state->toArray();
    }

    /**
     * @param  iterable<string>  $lines
     */
    public function process(iterable $lines): LogProcessingResult
    {
        $this->resetRun();

        foreach ($lines as $line) {
            $this->lines++;
            $event = $this->parser->parse($line);

            if ($event !== null) {
                $this->apply($event);
            }
        }

        return new LogProcessingResult(
            $this->laps,
            array_values($this->sessions),
            $this->seenDrivers(),
            new LogMetrics($this->lines, count($this->laps), $this->lapsDiscarded, $this->lapsRejected, $this->restarts, $this->playersCount),
            $this->joins,
            $this->corrections,
        );
    }

    private function resetRun(): void
    {
        $this->laps = [];
        $this->sessions = [];
        $this->drivers = [];
        $this->joins = [];
        $this->corrections = [];
        $this->lines = 0;
        $this->lapsDiscarded = 0;
        $this->lapsRejected = 0;
        $this->restarts = 0;
        $this->playersCount = null;
    }

    private function apply(object $event): void
    {
        if (! $event instanceof ServerRestarted && ! $event instanceof ObserverEvent) {
            $this->state->restartPending = false;
        }

        match (true) {
            $event instanceof CarCreated => $this->onCarCreated($event),
            $event instanceof CarConnected => $this->onCarConnected($event),
            $event instanceof CarDestroyed => $this->onCarDestroyed($event),
            $event instanceof DriverNamed => $this->onDriverNamed($event),
            $event instanceof SplitCompleted => $this->onSplit($event),
            $event instanceof LapCompleted => $this->onLap($event),
            $event instanceof LapRejected => $this->onRejected($event),
            $event instanceof Teleported => $this->onTeleported($event),
            $event instanceof SessionCreated => $this->onSessionCreated($event),
            $event instanceof SessionPhase => $this->onPhase($event),
            $event instanceof PlayersUpdated => $this->onPlayers($event),
            $event instanceof ServerRestarted => $this->onRestart($event),
            $event instanceof ObservedDriverJoined => $this->onObservedDriverJoined($event),
            $event instanceof ObservedDriverLeft => $this->onObservedDriverLeft($event),
            $event instanceof ObservedCarLocation => $this->onObservedCarLocation($event),
            $event instanceof ObservedLap => $this->onObservedLap($event),
            $event instanceof ObservedSession => $this->state->observedSession = ['session' => $event->session, 'track' => $event->track],
            $event instanceof ObserverStatus => $this->state->observerConnected = $event->connected,
            default => null,
        };

        if (isset($event->at)) {
            $this->state->lastAt = $event->at;
        }
    }

    private function onCarCreated(CarCreated $event): void
    {
        $previous = $this->state->cars[$event->carId] ?? null;
        $sameDriver = $previous !== null && $previous['steam_id'] === $event->steamId;

        $name = $sameDriver ? $previous['observed_name'] ?? $event->name : $event->name;

        $this->state->cars[$event->carId] = [
            'steam_id' => $event->steamId,
            'name' => $name,
            'runtime_name' => $sameDriver ? $previous['runtime_name'] : null,
            ...$this->observedDetails($sameDriver ? $previous : null),
        ];

        $this->see($event->steamId, $name, $event->at);
    }

    private function onCarConnected(CarConnected $event): void
    {
        $previous = $this->state->cars[$event->carId] ?? null;
        $sameDriver = $previous !== null && $previous['steam_id'] === $event->steamId;

        $this->state->cars[$event->carId] = [
            'steam_id' => $event->steamId,
            'name' => $sameDriver ? $previous['name'] : null,
            'runtime_name' => $event->runtimeName,
            ...$this->observedDetails($sameDriver ? $previous : null),
        ];

        if (($this->state->connections[$event->carId] ?? null) !== $event->steamId) {
            $this->state->connections[$event->carId] = $event->steamId;

            if (! $this->state->observerConnected) {
                $this->greet($event->carId, $event->at);
            }
        }

        $this->see($event->steamId, $sameDriver ? $previous['name'] : null, $event->at);
    }

    /**
     * @param  array{observed_name?: ?string, car_model?: ?string, car_brand?: ?string}|null  $entry
     * @return array{observed_name: ?string, car_model: ?string, car_brand: ?string}
     */
    private function observedDetails(?array $entry): array
    {
        return [
            'observed_name' => $entry['observed_name'] ?? null,
            'car_model' => $entry['car_model'] ?? null,
            'car_brand' => $entry['car_brand'] ?? null,
        ];
    }

    private function greet(string $carId, CarbonImmutable $at): void
    {
        $entry = $this->state->cars[$carId] ?? null;

        if ($entry === null || ($this->state->greeted[$carId] ?? null) === $entry['steam_id']) {
            return;
        }

        $this->state->greeted[$carId] = $entry['steam_id'];
        $this->joins[] = new DriverJoined($entry['steam_id'], $entry['runtime_name'], $at, $entry['car_model'] ?? null, $entry['car_brand'] ?? null);
    }

    private function onObservedDriverJoined(ObservedDriverJoined $event): void
    {
        $previous = $this->state->cars[$event->carId] ?? null;
        $sameDriver = $previous !== null && $previous['steam_id'] === $event->steamId;

        $this->state->observerConnected = true;
        $this->state->cars[$event->carId] = [
            'steam_id' => $event->steamId,
            'name' => $event->name ?? ($sameDriver ? $previous['name'] : null),
            'runtime_name' => $sameDriver ? $previous['runtime_name'] : null,
            'observed_name' => $event->name,
            'car_model' => $event->carModel,
            'car_brand' => $event->carBrand,
        ];

        $this->see($event->steamId, $event->name, $event->at);
    }

    /** The car stays known until the log closes the connection: its last lap may still be on the way. */
    private function onObservedDriverLeft(ObservedDriverLeft $event): void
    {
        $entry = $this->state->cars[$event->carId] ?? null;

        if ($entry !== null) {
            $this->see($entry['steam_id'], null, $event->at);
        }
    }

    private function onObservedCarLocation(ObservedCarLocation $event): void
    {
        if ($event->location === 'track') {
            $this->greet($event->carId, $event->at);
        }
    }

    private function onObservedLap(ObservedLap $event): void
    {
        $entry = $this->state->cars[$event->carId] ?? null;
        $model = $entry['car_model'] ?? null;
        $brand = $entry['car_brand'] ?? null;

        $this->forgetOldLaps($event->at);
        $match = $this->matchingLap($this->state->pendingLaps, $event->carId, $event->lapMs);

        if ($match === null) {
            $this->state->observedLaps[] = [
                'car_id' => $event->carId,
                'lap_ms' => $event->lapMs,
                'at' => $event->at->getTimestampMs(),
                'valid' => $event->isValid,
                'car_model' => $model,
                'car_brand' => $brand,
            ];

            return;
        }

        $pending = $this->state->pendingLaps[$match];
        array_splice($this->state->pendingLaps, $match, 1);

        foreach ($this->laps as $index => $lap) {
            if ($lap->sourceHash === $pending['hash']) {
                $this->laps[$index] = $lap->observed($model, $brand, $event->isValid);

                return;
            }
        }

        $this->corrections[] = new LapCorrection($pending['hash'], $model, $brand, $event->isValid, CarbonImmutable::createFromTimestampMs($pending['at'], 'UTC'));
    }

    private function forgetOldLaps(CarbonImmutable $at): void
    {
        $now = $at->getTimestampMs();
        $isRecent = static fn (array $lap): bool => abs($now - $lap['at']) <= self::LAP_MATCH_WINDOW_MS;

        $this->state->pendingLaps = array_values(array_filter($this->state->pendingLaps, $isRecent));
        $this->state->observedLaps = array_values(array_filter($this->state->observedLaps, $isRecent));
    }

    /**
     * @param  list<array{car_id: string, lap_ms: int, ...}>  $laps
     */
    private function matchingLap(array $laps, string $carId, int $lapMs): ?int
    {
        $match = null;
        $closest = self::LAP_MATCH_TOLERANCE_MS + 1;

        foreach ($laps as $index => $lap) {
            $difference = abs($lap['lap_ms'] - $lapMs);

            if ($lap['car_id'] === $carId && $difference < $closest) {
                $match = $index;
                $closest = $difference;
            }
        }

        return $match;
    }

    private function onCarDestroyed(CarDestroyed $event): void
    {
        if (! $event->byConnection) {
            $this->state->connections[$event->carId] = $event->steamId;

            return;
        }

        unset($this->state->connections[$event->carId], $this->state->greeted[$event->carId]);

        $entry = $this->state->cars[$event->carId] ?? null;

        if ($entry !== null && $entry['steam_id'] === $event->steamId) {
            unset($this->state->cars[$event->carId], $this->state->lapNumbers[$event->carId], $this->state->teleports[$event->carId]);
        }

        $this->see($event->steamId, null, $event->at);
    }

    private function onDriverNamed(DriverNamed $event): void
    {
        $entry = $this->state->cars[$event->carId] ?? null;

        if ($entry === null || $entry['steam_id'] !== $event->steamId || ($entry['name'] ?? '') !== '') {
            return;
        }

        $this->state->cars[$event->carId]['name'] = $event->name;
        $this->see($event->steamId, $event->name, $event->at);
    }

    private function onSplit(SplitCompleted $event): void
    {
        $this->state->lapNumbers[$event->carId] = $event->lapNumber;
    }

    private function onLap(LapCompleted $event): void
    {
        $entry = $this->state->cars[$event->carId] ?? null;
        $lapNumber = $this->state->lapNumbers[$event->carId] ?? null;
        $teleportedAt = $this->state->teleports[$event->carId] ?? null;
        unset($this->state->lapNumbers[$event->carId], $this->state->teleports[$event->carId]);

        if ($entry === null) {
            $this->lapsDiscarded++;

            return;
        }

        $hash = hash('sha256', $event->rawLine);
        $lap = new AttributedLap(
            $entry['steam_id'],
            $entry['name'],
            $entry['runtime_name'],
            $event->lapMs,
            $lapNumber,
            ! $this->startedBeforeTeleport($event, $teleportedAt),
            $event->at,
            $this->state->session['hash'] ?? null,
            $hash,
            $entry['car_model'] ?? null,
            $entry['car_brand'] ?? null,
        );

        $this->forgetOldLaps($event->at);
        $match = $this->matchingLap($this->state->observedLaps, $event->carId, $event->lapMs);

        if ($match === null) {
            $this->state->pendingLaps[] = ['car_id' => $event->carId, 'lap_ms' => $event->lapMs, 'at' => $event->at->getTimestampMs(), 'hash' => $hash];
        } else {
            $observed = $this->state->observedLaps[$match];
            array_splice($this->state->observedLaps, $match, 1);
            $lap = $lap->observed($observed['car_model'], $observed['car_brand'], $observed['valid']);
        }

        $this->laps[] = $lap;

        $this->see($entry['steam_id'], null, $event->at);
    }

    private function startedBeforeTeleport(LapCompleted $event, ?string $teleportedAt): bool
    {
        if ($teleportedAt === null) {
            return false;
        }

        $teleport = CarbonImmutable::createFromFormat('Y-m-d H:i:s.v', $teleportedAt, 'UTC');
        $elapsedMs = $event->at->getTimestampMs() - $teleport->getTimestampMs();

        return $event->lapMs > $elapsedMs;
    }

    private function onTeleported(Teleported $event): void
    {
        $this->state->teleports[$event->carId] = $event->at->format('Y-m-d H:i:s.v');
    }

    private function onRejected(LapRejected $event): void
    {
        unset($this->state->lapNumbers[$event->carId]);
        $this->lapsRejected++;
    }

    private function onSessionCreated(SessionCreated $event): void
    {
        $this->closeSession($event->at);

        $hash = hash('sha256', $event->rawLine);
        $this->state->session = [
            'type' => $event->type->value,
            'started_at' => $event->at->format('Y-m-d H:i:s.v'),
            'hash' => $hash,
        ];
        $this->state->phase = null;
        $this->state->lapNumbers = [];
        $this->state->teleports = [];
        $this->sessions[$hash] = new LoggedSession($event->type, $event->at, null, $hash);
    }

    private function onPhase(SessionPhase $event): void
    {
        $this->state->phase = $event->phase;

        if ($event->phase === 'Ended') {
            $this->closeSession($event->at);
        }
    }

    private function onPlayers(PlayersUpdated $event): void
    {
        $this->playersCount = $event->count;
    }

    private function onRestart(ServerRestarted $event): void
    {
        if (! $this->state->restartPending) {
            $this->restarts++;
        }

        $this->closeSession($event->at ?? $this->state->lastAt);
        $this->state->cars = [];
        $this->state->connections = [];
        $this->state->greeted = [];
        $this->state->observedSession = null;
        $this->state->observerConnected = false;
        $this->state->lapNumbers = [];
        $this->state->teleports = [];
        $this->state->phase = null;
        $this->state->restartPending = true;
    }

    private function closeSession(?CarbonImmutable $at): void
    {
        $session = $this->state->session;

        if ($session === null) {
            return;
        }

        $startedAt = CarbonImmutable::createFromFormat('Y-m-d H:i:s.v', $session['started_at'], 'UTC');
        $this->sessions[$session['hash']] = new LoggedSession(
            SessionType::from($session['type']),
            $startedAt,
            $at ?? $startedAt,
            $session['hash'],
        );
        $this->state->session = null;
    }

    private function see(string $steamId, ?string $name, CarbonImmutable $at): void
    {
        $known = $this->drivers[$steamId] ?? null;

        $this->drivers[$steamId] = [
            'name' => $name ?? $known['name'] ?? null,
            'first' => $known['first'] ?? $at,
            'last' => $at,
        ];
    }

    /**
     * @return list<SeenDriver>
     */
    private function seenDrivers(): array
    {
        $drivers = [];

        foreach ($this->drivers as $steamId => $driver) {
            $drivers[] = new SeenDriver((string) $steamId, $driver['name'], $driver['first'], $driver['last']);
        }

        return $drivers;
    }
}
