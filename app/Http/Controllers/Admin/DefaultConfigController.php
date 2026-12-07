<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\DefaultConfig\DeleteDefaultConfig;
use App\Actions\DefaultConfig\SaveDefaultConfig;
use App\Actions\Proposals\ProposalListing;
use App\Enums\Game;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateAccDefaultConfigRequest;
use App\Http\Requests\UpdateDefaultConfigRequest;
use App\Models\Server;
use App\Models\User;
use App\Support\AdminServerTabs;
use App\Support\Translations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DefaultConfigController extends Controller
{
    public function show(Request $request, Translations $translations, ProposalListing $listing, AdminServerTabs $tabs): Response
    {
        $acc = $tabs->requestedAcc($request);
        $server = $acc ?? $this->activeServer();
        $config = $server->defaultConfig()->with('cars:id')->first();

        return Inertia::render('admin/default-config', [
            'pageTranslations' => $translations->forGroups(['admin', 'props']),
            'serverTabs' => $tabs->props($acc),
            'options' => $listing->options(),
            'accOptions' => $acc === null ? null : $listing->accOptions(),
            'config' => $config === null ? null : [
                'track_id' => $config->track_id,
                'car_ids' => $config->cars->pluck('id')->sort()->values()->all(),
                'category' => $config->category?->value,
                'custom_title' => $config->custom_title,
            ],
            'server' => ['id' => $server->id, 'name' => $server->name, 'slug' => $server->slug, 'game' => $server->game->value],
        ]);
    }

    public function update(UpdateDefaultConfigRequest $request, SaveDefaultConfig $saveDefaultConfig): RedirectResponse
    {
        $user = $request->user();
        assert($user instanceof User);

        $saveDefaultConfig->handle(
            $user,
            $this->activeServer(),
            $request->integer('track_id'),
            $request->carIds(),
            $request->customTitle(),
        );

        return back();
    }

    public function updateAcc(UpdateAccDefaultConfigRequest $request, Server $server, SaveDefaultConfig $saveDefaultConfig): RedirectResponse
    {
        $user = $request->user();
        assert($user instanceof User);
        abort_unless($server->game === Game::Acc, 404);

        $saveDefaultConfig->handle($user, $server, $request->integer('track_id'), [], $request->customTitle(), $request->category());

        return back();
    }

    public function destroy(Request $request, DeleteDefaultConfig $deleteDefaultConfig, AdminServerTabs $tabs): RedirectResponse
    {
        $user = $request->user();
        assert($user instanceof User);

        $deleteDefaultConfig->handle($user, $tabs->requestedAcc($request) ?? $this->activeServer());

        return back();
    }

    private function activeServer(): Server
    {
        return Server::query()->primary()->firstOrFail();
    }
}
