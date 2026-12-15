<?php

declare(strict_types=1);

namespace App\Integration\Server\Log\Events;

use Carbon\CarbonImmutable;

final readonly class ObservedDriverLeft implements ObserverEvent
{
    public function __construct(
        public string $carId,
        public CarbonImmutable $at,
    ) {}
}
