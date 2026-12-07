<?php

declare(strict_types=1);

namespace App\Actions\Servers;

use App\Actions\Stats\LogResults;
use App\Actions\Stats\RecordBestLaps;
use App\Enums\Game;
use App\Enums\ResultSource;
use App\Integration\Server\Log\AccResultParser;
use App\Integration\Server\Log\Data\AccResultSession;
use App\Integration\Server\Log\Data\LogMetrics;
use App\Integration\Server\Log\SessionType;
use App\Models\Car;
use App\Models\Lap;
use App\Models\RaceResult;
use App\Models\Server;
use App\Models\ServerSession;
use App\Models\Track;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

class IngestAccResults
{
    private const INSERT_CHUNK = 500;

    public function __construct(
        private readonly AccResultParser $parser,
        private readonly RecordDrivers $recordDrivers,
        private readonly RecordBestLaps $recordBestLaps,
    ) {}

    public function endedAt(string $line): ?CarbonImmutable
    {
        return $this->parser->endedAt($line);
    }

    /**
     * @param  list<string>  $lines
     */
    public function handle(Server $server, array $lines): LogMetrics
    {
        $laps = 0;
        $discarded = 0;

        foreach ($lines as $line) {
            $session = $this->parser->parse($line);

            if ($session === null) {
                continue;
            }

            $this->persist($server, $session);

            $laps += count($session->laps);
            $discarded += $session->lapsDiscarded;
        }

        return new LogMetrics(count($lines), $laps, $discarded, 0, 0, null);
    }

    private function persist(Server $server, AccResultSession $result): void
    {
        $trackId = $this->trackFor($server, $result->trackName);
        $driverIds = $this->drivers($result);
        $carIds = $this->cars($result);

        $session = ServerSession::query()->firstOrCreate(
            ['server_id' => $server->id, 'source_line_hash' => $result->sourceHash],
            [
                'type' => $result->type,
                'started_at' => $result->startedAt,
                'ended_at' => $result->endedAt,
                'track_id' => $trackId,
                'week_id' => null,
                'cycle_index' => null,
            ],
        );

        $rows = [];
        $countable = [];

        foreach ($result->laps as $lap) {
            $rows[] = [
                'server_id' => $server->id,
                'server_session_id' => $session->id,
                'driver_id' => $driverIds[$lap->steamId],
                'car_id' => $carIds[$lap->carModel] ?? null,
                'track_id' => $trackId,
                'lap_ms' => $lap->lapMs,
                'lap_number' => $lap->lapNumber,
                'is_valid' => $lap->isValid,
                'recorded_at' => $lap->recordedAt->utc()->format('Y-m-d H:i:s.vP'),
                'source_hash' => $lap->sourceHash,
            ];
        }

        foreach ($rows as $row) {
            if ($row['car_id'] !== null && $row['is_valid'] !== false) {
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

        if ($result->type === SessionType::Race) {
            $this->storeResults($session, $result, $driverIds, $carIds);
        }
    }

    /**
     * @param  array<string, int>  $driverIds
     * @param  array<int, int>  $carIds
     */
    private function storeResults(ServerSession $session, AccResultSession $result, array $driverIds, array $carIds): void
    {
        $leader = $result->standings[0] ?? null;
        $now = now();
        $rows = [];

        foreach ($result->standings as $standing) {
            $driverId = $driverIds[$standing->steamId] ?? null;

            if ($leader === null || $driverId === null || isset($rows[$driverId])) {
                continue;
            }

            $lapped = $standing->lapCount < $leader->lapCount;
            $classified = $standing->lapCount * 100 >= $leader->lapCount * LogResults::CLASSIFIED_PERCENT;
            $total = $classified ? $standing->totalMs : null;

            $rows[$driverId] = [
                'server_session_id' => $session->id,
                'week_id' => null,
                'cycle_index' => null,
                'driver_id' => $driverId,
                'car_id' => $carIds[$standing->carModel] ?? null,
                'position' => count($rows) + 1,
                'laps_completed' => $standing->lapCount,
                'total_ms' => $total,
                'gap_ms' => $total !== null && ! $lapped && $leader->totalMs !== null ? $total - $leader->totalMs : null,
                'lapped' => $lapped,
                'best_lap_ms' => $standing->bestLapMs,
                'grid_position' => null,
                'classified' => $classified,
                'source' => ResultSource::Server->value,
                'created_at' => $now,
            ];
        }

        RaceResult::query()->where('server_session_id', $session->id)->delete();

        if ($rows !== []) {
            RaceResult::query()->insert(array_values($rows));
        }
    }

    private function trackFor(Server $server, string $trackName): int
    {
        $track = Track::query()->ofGame(Game::Acc)->where('token', $trackName)->first();

        if ($track !== null) {
            return $track->id;
        }

        Log::warning('ACC result on a track missing from the catalog; created it inactive', ['server' => $server->slug, 'track' => $trackName]);

        return Track::query()->create([
            'game' => Game::Acc,
            'mode' => null,
            'token' => $trackName,
            'display' => $trackName,
            'track' => $trackName,
            'layout' => '',
            'event_name' => '',
            'max_pit_slot' => 0,
            'active' => false,
            'proposable' => false,
        ])->id;
    }

    /**
     * @return array<string, int>
     */
    private function drivers(AccResultSession $result): array
    {
        $info = [];

        foreach ($result->drivers as $seen) {
            $info[$seen->steamId] = ['name' => $seen->name, 'first' => $seen->firstSeen, 'last' => $seen->lastSeen];
        }

        return $this->recordDrivers->handle($info);
    }

    /**
     * @return array<int, int>
     */
    private function cars(AccResultSession $result): array
    {
        $models = [];

        foreach ($result->laps as $lap) {
            $models[] = (string) $lap->carModel;
        }

        foreach ($result->standings as $standing) {
            $models[] = (string) $standing->carModel;
        }

        $ids = [];

        foreach (Car::query()->ofGame(Game::Acc)->whereIn('internal_name', array_values(array_unique($models)))->pluck('id', 'internal_name') as $model => $id) {
            $ids[(int) $model] = (int) $id;
        }

        return $ids;
    }
}
