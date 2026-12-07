<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Servers\ApplyAccOverride;
use App\Actions\Servers\EndServerOverride;
use App\Actions\Servers\ServerOverrideResult;
use App\Enums\ConfigApplicationStatus;
use App\Enums\Game;
use App\Enums\ReconcileResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAccOverrideRequest;
use App\Models\ConfigApplication;
use App\Models\Server;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function destroy(Request $request, Server $server, EndServerOverride $endServerOverride): RedirectResponse
    {
        abort_unless($server->game === Game::Acc, 404);

        $user = $request->user();
        assert($user instanceof User);

        $result = $endServerOverride->handle($user, $server);

        Inertia::flash('toast', match ($result) {
            null => ['type' => 'warning', 'message' => __('admin.override.noneActive')],
            ReconcileResult::Paused => ['type' => 'warning', 'message' => __('admin.override.endedPaused')],
            ReconcileResult::Busy => ['type' => 'warning', 'message' => __('admin.override.endedBusy')],
            ReconcileResult::NoConfig => ['type' => 'warning', 'message' => __('admin.override.endedNoConfig')],
            ReconcileResult::Failed => ['type' => 'error', 'message' => __('admin.override.endedFailed', ['error' => $this->lastError($server)])],
            default => ['type' => 'success', 'message' => __('admin.override.ended')],
        });

        return to_route('admin.override.show', ['server' => $server->slug]);
    }

    private function lastError(Server $server): string
    {
        return (string) ConfigApplication::query()
            ->where('server_id', $server->id)
            ->where('status', ConfigApplicationStatus::Failed)
            ->orderByDesc('id')
            ->value('error');
    }
}
