<?php

declare(strict_types=1);

namespace App\Integration\Server\Log\Data;

use App\Integration\Server\Log\SessionType;
use Carbon\CarbonImmutable;

final readonly class AccResultSession
{
    /**
     * @param  list<AccResultLap>  $laps
     * @param  list<AccResultStanding>  $standings  leaderboard order, only cars that completed a lap
     * @param  list<SeenDriver>  $drivers
     */
    public function __construct(
        public string $fileName,
        public SessionType $type,
        public string $trackName,
        public CarbonImmutable $startedAt,
        public CarbonImmutable $endedAt,
        public string $sourceHash,
        public array $laps,
        public array $standings,
        public array $drivers,
        public int $lapsDiscarded,
    ) {}
}
