<?php

declare(strict_types=1);

namespace App\Integration\Server\Log\Events;

use Carbon\CarbonImmutable;

final readonly class ObserverStatus implements ObserverEvent
{
    public function __construct(
        public bool $connected,
        public CarbonImmutable $at,
    ) {}
}
