<?php

declare(strict_types=1);

namespace App\Integration\Server\Log\Data;

use Carbon\CarbonImmutable;

final readonly class AccResultLap
{
    public function __construct(
        public int $carId,
        public int $carModel,
        public string $steamId,
        public int $lapNumber,
        public int $lapMs,
        public bool $isValid,
        public CarbonImmutable $recordedAt,
        public string $sourceHash,
    ) {}
}
