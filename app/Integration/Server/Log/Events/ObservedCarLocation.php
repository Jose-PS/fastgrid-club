<?php

declare(strict_types=1);

namespace App\Integration\Server\Log\Events;

use Carbon\CarbonImmutable;

final readonly class ObservedCarLocation implements ObserverEvent
{
    public function __construct(
        public string $carId,
        public string $location,
        public CarbonImmutable $at,
    ) {}
}
