<?php

declare(strict_types=1);

namespace App\Integration\Server\Log\Data;

use Carbon\CarbonImmutable;

final readonly class DriverJoined
{
    public function __construct(
        public string $steamId,
        public ?string $carRuntimeName,
        public CarbonImmutable $joinedAt,
        public ?string $carModel = null,
        public ?string $carBrand = null,
    ) {}
}
