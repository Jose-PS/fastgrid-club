<?php

declare(strict_types=1);

namespace App\Integration\Server\Log\Data;

use Carbon\CarbonImmutable;

final readonly class LapCorrection
{
    public function __construct(
        public string $sourceHash,
        public ?string $carModel,
        public ?string $carBrand,
        public bool $isValid,
        public CarbonImmutable $recordedAt,
    ) {}
}
