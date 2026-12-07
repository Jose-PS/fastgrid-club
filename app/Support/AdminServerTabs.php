<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Game;
use App\Models\Server;
use Illuminate\Http\Request;

final class AdminServerTabs
{
    public function requestedAcc(Request $request): ?Server
    {
        $slug = $request->input('server');

        if (! is_string($slug) || $slug === '') {
            return null;
        }

        return Server::query()->where('game', Game::Acc)->where('slug', $slug)->first();
    }

    /**
     * @return array{items: list<array{slug: string, game: string, is_active: bool}>, selected: string|null}
     */
    public function props(?Server $acc): array
    {
        $selected = $acc ?? Server::query()->primary()->first();

        return [
            'items' => array_values(Server::query()->orderBy('id')->get()
                ->map(fn (Server $server): array => ['slug' => $server->slug, 'game' => $server->game->value, 'is_active' => $server->is_active])
                ->all()),
            'selected' => $selected?->slug,
        ];
    }
}
