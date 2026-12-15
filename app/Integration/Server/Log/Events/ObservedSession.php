<?php

declare(strict_types=1);

namespace App\Integration\Server\Log\Events;

use Carbon\CarbonImmutable;

final readonly class ObservedSession implements ObserverEvent
{
    public function __construct(
        public ?string $session,
        public ?string $track,
        public CarbonImmutable $at,
    ) {}
}
