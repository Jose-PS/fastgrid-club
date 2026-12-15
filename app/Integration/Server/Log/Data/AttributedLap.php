<?php

declare(strict_types=1);

namespace App\Integration\Server\Log\Data;

use Carbon\CarbonImmutable;

final readonly class AttributedLap
{
    public function __construct(
        public string $steamId,
        public ?string $driverName,
        public ?string $carRuntimeName,
        public int $lapMs,
        public ?int $lapNumber,
        public bool $isValid,
        public CarbonImmutable $recordedAt,
        public ?string $sessionKey,
        public string $sourceHash,
        public ?string $carModel = null,
        public ?string $carBrand = null,
    ) {}

    public function observed(?string $carModel, ?string $carBrand, bool $isValid): self
    {
        return new self(
            $this->steamId,
            $this->driverName,
            $this->carRuntimeName,
            $this->lapMs,
            $this->lapNumber,
            $this->isValid && $isValid,
            $this->recordedAt,
            $this->sessionKey,
            $this->sourceHash,
            $carModel ?? $this->carModel,
            $carModel === null ? $this->carBrand : $carBrand,
        );
    }
}
