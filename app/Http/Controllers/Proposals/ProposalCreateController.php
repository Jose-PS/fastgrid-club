<?php

declare(strict_types=1);

namespace App\Http\Controllers\Proposals;

use App\Actions\Proposals\ProposalListing;
use App\Actions\Proposals\TargetWeek;
use App\Actions\Proposals\ViewerAccess;
use App\Actions\Proposals\WeekPayload;
use App\Enums\Game;
use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Models\User;
use App\Support\Translations;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProposalCreateController extends Controller
{
    public function __invoke(
        Game $game,
        Request $request,
        Translations $translations,
        TargetWeek $targetWeek,
        ProposalListing $listing,
        ViewerAccess $access,
        WeekPayload $weekPayload,
    ): Response {
        $now = CarbonImmutable::now();
        $server = Server::query()->activeOf($game)->firstOrFail();
        $week = $targetWeek->find($server, $now);

        /** @var User|null $user */
        $user = $request->user();
        $state = $access->state($user);
        $ownIds = $access->ownProposalIds($week, $user);

        return Inertia::render('proposals/new', [
            'pageTranslations' => $translations->forGroups(['props', 'game', "meta.{$game->value}"]),
            'game' => $game->value,
            'week' => $week === null ? null : $weekPayload->make($week, $now),
            'viewer' => [
                'state' => $state,
                'proposalLimitReached' => $access->limitReached($state, $ownIds),
            ],
            ...($game === Game::Acc ? ['options' => $listing->accOptions()] : ['catalog' => $listing->catalog()]),
        ]);
    }
}
