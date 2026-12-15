<?php

declare(strict_types=1);

namespace App\Actions\Servers;

use App\Enums\Game;
use App\Models\Car;
use App\Models\Week;

class ResolveObservedCar
{
    /** The game shows the car name without the variant that the catalog appends after " - ". */
    public function handle(?Week $week, ?string $model, ?string $brand): ?Car
    {
        if ($model === null) {
            return null;
        }

        $cars = Car::query()
            ->ofGame(Game::Evo)
            ->where(fn ($query) => $query
                ->whereRaw('lower(display_name) = lower(?)', [$model])
                ->orWhereRaw("lower(split_part(display_name, ' - ', 1)) = lower(?)", [$model]))
            ->when($brand !== null, fn ($query) => $query->whereRaw('lower(brand) = lower(?)', [$brand]))
            ->orderByDesc('active')
            ->orderBy('id')
            ->get();

        $weekCarIds = $week?->cars->modelKeys() ?? [];

        return $cars->whereIn('id', $weekCarIds)->sortBy('id')->first() ?? $cars->first();
    }
}
