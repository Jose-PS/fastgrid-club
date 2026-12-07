<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Game;
use App\Support\HomePage;
use App\Support\Translations;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(Request $request, HomePage $homePage, Translations $translations): Response
    {
        return Inertia::render('welcome', [
            'pageTranslations' => $translations->forGroups(['hero', 'status', 'week', 'strip', 'cal', 'lb', 'res', 'donate']),
            ...$homePage->props(Game::Evo, $request),
        ]);
    }
}
