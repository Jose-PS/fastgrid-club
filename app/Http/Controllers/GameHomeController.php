<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Game;
use App\Models\Server;
use App\Support\HomePage;
use App\Support\Translations;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GameHomeController extends Controller
{
    public function __invoke(Request $request, Game $game, HomePage $homePage, Translations $translations): Response
    {
        Server::query()->activeOf($game)->firstOrFail();

        return Inertia::render('game', [
            'pageTranslations' => $translations->forGroups(['hero', 'status', 'week', 'strip', 'cal', 'lb', 'res', 'donate', 'game', "meta.{$game->value}", 'props.group']),
            'game' => $game->value,
            ...$homePage->props($game, $request),
        ]);
    }
}
