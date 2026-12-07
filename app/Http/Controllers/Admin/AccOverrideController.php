<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Servers\ApplyAccOverride;
use App\Actions\Servers\ServerOverrideResult;
use App\Enums\Game;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAccOverrideRequest;
use App\Models\Server;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class AccOverrideController extends Controller
{
    public function store(StoreAccOverrideRequest $request, Server $server, ApplyAccOverride $applyAccOverride): RedirectResponse
    {
        abort_unless($server->game === Game::Acc, 404);

        $user = $request->user();
        assert($user instanceof User);

        $result = $applyAccOverride->handle($user, $server, $request->accInput());

        if ($result->status === ServerOverrideResult::FAILED) {
            return back()->withErrors(['agent' => __('admin.accOverride.failed', ['error' => (string) $result->error])]);
        }

        Inertia::flash('toast', $result->ok()
            ? ['type' => 'success', 'message' => __('admin.accOverride.applied')]
            : ['type' => 'warning', 'message' => __('admin.override.busy')]);

        return to_route('admin.override.show', ['server' => $server->slug]);
    }
}
