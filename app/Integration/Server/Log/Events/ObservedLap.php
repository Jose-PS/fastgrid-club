<?php

declare(strict_types=1);

namespace App\Integration\Server\Log\Events;

use Carbon\CarbonImmutable;

final readonly class ObservedLap implements ObserverEvent
{
    /**
     * @param  list<int>  $sectors
     */
    public function __construct(
        public string $carId,
        public int $lapMs,
        public bool $isValid,
        public ?string $lapId,
        public array $sectors,
        public CarbonImmutable $at,
    ) {}
}
