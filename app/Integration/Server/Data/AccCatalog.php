<?php

declare(strict_types=1);

namespace App\Integration\Server\Data;

final readonly class AccCatalog
{
    /**
     * @param  list<AccCatalogTrack>  $tracks
     * @param  list<AccCarGroup>  $carGroups
     * @param  list<AccCatalogCar>  $cars
     */
    public function __construct(
        public array $tracks,
        public array $carGroups,
        public array $cars = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromMetadata(array $data): self
    {
        $tracks = array_map(
            fn (array $track): AccCatalogTrack => new AccCatalogTrack(
                (string) $track['id'],
                (string) ($track['name'] ?? $track['id']),
                (bool) ($track['dlc'] ?? false),
                (int) ($track['pit_boxes'] ?? 0),
                (int) ($track['max_slots'] ?? 0),
            ),
            array_values(array_filter((array) ($data['tracks'] ?? []), fn (mixed $track): bool => is_array($track) && isset($track['id']))),
        );

        $carGroups = array_map(
            fn (array $group): AccCarGroup => new AccCarGroup(
                (string) $group['id'],
                (string) ($group['name'] ?? $group['id']),
                (bool) ($group['dlc'] ?? false),
            ),
            array_values(array_filter((array) ($data['carGroups'] ?? []), fn (mixed $group): bool => is_array($group) && isset($group['id']))),
        );

        $cars = array_map(
            fn (array $car): AccCatalogCar => new AccCatalogCar(
                (int) $car['id'],
                (string) ($car['name'] ?? $car['id']),
                isset($car['carGroup']) ? (string) $car['carGroup'] : null,
                (bool) ($car['dlc'] ?? false),
            ),
            array_values(array_filter((array) ($data['cars'] ?? []), fn (mixed $car): bool => is_array($car) && isset($car['id']) && is_numeric($car['id']))),
        );

        return new self($tracks, $carGroups, $cars);
    }
}
