<?php

declare(strict_types=1);

namespace App\Enums;

use Closure;

enum Game: string
{
    case Evo = 'evo';
    case Acc = 'acc';

    public function hasWeeklyVoting(): bool
    {
        return match ($this) {
            self::Evo, self::Acc => true,
        };
    }

    public function hasWeeklyPlan(): bool
    {
        return match ($this) {
            self::Evo, self::Acc => true,
        };
    }

    public function ingestsLogs(): bool
    {
        return match ($this) {
            self::Evo, self::Acc => true,
        };
    }

    /**
     * @param  Closure(self): bool  $supports
     * @return list<string>
     */
    public static function valuesWhere(Closure $supports): array
    {
        return array_values(array_map(
            fn (self $game): string => $game->value,
            array_filter(self::cases(), fn (self $game): bool => $supports($game)),
        ));
    }
}
