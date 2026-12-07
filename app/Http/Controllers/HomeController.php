<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Donations\DonationPayload;
use App\Enums\Game;
use App\Support\HomePage;
use App\Support\Translations;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(Request $request, HomePage $homePage, DonationPayload $donationPayload, Translations $translations): Response
    {
        $donation = $donationPayload->get();
        $summaries = array_values(array_filter(array_map(
            fn (Game $game): ?array => $homePage->summary($game, $request),
            Game::cases(),
        )));

        return Inertia::render('welcome', [
            'pageTranslations' => $translations->forGroups(['hero', 'status', 'week', 'cal', 'lb', 'donate', 'game', 'props.group']),
            'donation' => $donation['visible'] ? $donation : null,
            'games' => $summaries,
            ...$homePage->bestLapsTables(
                array_map(fn (array $summary): Game => Game::from($summary['game']), $summaries),
                $request,
            ),
        ]);
    }
}
