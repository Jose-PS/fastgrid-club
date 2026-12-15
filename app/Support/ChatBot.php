<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Game;
use App\Integration\Server\Data\LiveDriver;
use App\Integration\Server\Data\LiveSnapshot;
use App\Models\Server;

final class ChatBot
{
    public function steamId(): ?string
    {
        $steamId = trim((string) config('mvp.chat_bot.steam_id'));

        return $steamId === '' ? null : $steamId;
    }

    /** The live payload has no SteamID, so the bot is matched by its visible name and removed once at most. */
    public function withoutBot(Server $server, LiveSnapshot $live): LiveSnapshot
    {
        if ($server->game !== Game::Evo || $this->steamId() === null) {
            return $live;
        }

        $index = array_search(
            trim((string) config('mvp.chat_bot.name')),
            array_map(static fn (LiveDriver $driver): string => trim($driver->name), $live->drivers),
            true,
        );

        if ($index === false) {
            return $live;
        }

        $drivers = $live->drivers;
        unset($drivers[$index]);

        return new LiveSnapshot($live->running, max(0, $live->players - 1), array_values($drivers), $live->session, $live->phase);
    }
}
