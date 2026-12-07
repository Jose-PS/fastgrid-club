<?php

declare(strict_types=1);

namespace App\Integration\Server\Data;

final readonly class AccCatalogTrack
{
    public function __construct(
        public string $id,
        public string $name,
        public bool $isDlc,
        public int $pitBoxes,
        public int $maxSlots,
    ) {}
}
