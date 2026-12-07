<?php

declare(strict_types=1);

namespace App\Integration\Server\Data;

final readonly class AccCatalogCar
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $carGroup,
        public bool $isDlc,
    ) {}
}
