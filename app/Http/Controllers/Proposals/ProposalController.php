<?php

declare(strict_types=1);

namespace App\Http\Controllers\Proposals;

use App\Actions\Proposals\CreateProposal;
use App\Actions\Proposals\WithdrawProposal;
use App\Enums\Game;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAccProposalRequest;
use App\Http\Requests\StoreProposalRequest;
use App\Models\Proposal;
use App\Models\Server;
use App\Models\User;
use App\Support\PublicRoutes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProposalController extends Controller
{
    public function store(Game $game, Request $request, CreateProposal $createProposal): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $server = Server::query()->activeOf($game)->first();

        if ($server === null) {
            throw ValidationException::withMessages(['proposal' => __('props.closed')]);
        }

        if ($game === Game::Acc) {
            $validated = app(StoreAccProposalRequest::class);
            $createProposal->handle($user, $server, (int) $validated->validated('track_id'), [], $validated->category());
        } else {
            $validated = app(StoreProposalRequest::class);
            $createProposal->handle($user, $server, (int) $validated->validated('track_id'), $validated->carIds());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('props.added')]);

        return self::toProposals($request, $game);
    }

    public function destroy(Game $game, Request $request, Proposal $proposal, WithdrawProposal $withdrawProposal): RedirectResponse
    {
        abort_unless($proposal->isOfGame($game), 404);

        /** @var User $user */
        $user = $request->user();

        $withdrawProposal->handle($user, $proposal);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('props.withdrawn')]);

        return self::toProposals($request, $game);
    }

    /** Back to the proposals page of the game, in the language of the page that sent the request. */
    public static function toProposals(Request $request, Game $game): RedirectResponse
    {
        return redirect()->to(PublicRoutes::path('proposals', PublicRoutes::localeFromReferer($request), ['game' => $game]));
    }
}
