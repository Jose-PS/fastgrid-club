<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Game;
use Illuminate\Support\Facades\Cache;

final class HomeStatsCache
{
    public const BEST_LAPS_TTL = 30;

    public const RESULTS_TTL = 60;

    private const BEST_LAPS_VERSION = 'stats.best_laps.version';

    private const RESULTS_VERSION = 'stats.results.version';

    public static function bestLapsKey(?int $trackId, ?int $carId, int $page, Game $game = Game::Evo, ?string $category = null, int $perPage = HomeStats::PER_PAGE, string $pageName = HomeStats::LAPS_PAGE_NAME): string
    {
        $version = (int) Cache::get(self::BEST_LAPS_VERSION, 0);

        return 'stats.best_laps.v'.$version.'.g'.$game->value.'.t'.($trackId ?? 'all').'.c'.($carId ?? 'all').'.k'.($category ?? 'all').'.p'.$page.'.n'.$perPage.'.r'.$pageName;
    }

    public static function resultsKey(?int $heatId, int $page, Game $game = Game::Evo): string
    {
        $version = (int) Cache::get(self::RESULTS_VERSION, 0);

        return 'stats.results.v'.$version.'.g'.$game->value.'.h'.($heatId ?? 'latest').'.p'.$page;
    }

    public static function forgetBestLaps(): void
    {
        Cache::increment(self::BEST_LAPS_VERSION);
    }

    public static function forgetResults(): void
    {
        Cache::increment(self::RESULTS_VERSION);
    }
}
