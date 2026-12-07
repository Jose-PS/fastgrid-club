<?php

declare(strict_types=1);

namespace App\Integration\Server\Log\Data;

final readonly class AccResultStanding
{
    public function __construct(
        public string $steamId,
        public int $carModel,
        public int $lapCount,
        public ?int $totalMs,
        public ?int $bestLapMs,
    ) {}
}
