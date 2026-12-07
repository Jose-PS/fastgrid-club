<?php

declare(strict_types=1);

namespace App\Actions\Proposals;

use App\Enums\Game;
use App\Enums\WeekStatus;
use App\Models\Server;
use App\Models\Week;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class TargetWeek
{
    public function find(Server $server, ?CarbonImmutable $now = null): ?Week
    {
        $now ??= CarbonImmutable::now();

        if (! $server->is_active) {
            return null;
        }

        return Week::query()
            ->where('server_id', $server->id)
            ->where('status', WeekStatus::Voting)
            ->where('voting_closes_at', '>', $now->subSecond())
            ->orderBy('starts_at')
            ->first();
    }

    /** The public EVO pages: the voting week of the active EVO server, in a single query. */
    public function forPrimary(?CarbonImmutable $now = null): ?Week
    {
        $now ??= CarbonImmutable::now();

        return Week::query()
            ->whereHas('server', fn (Builder $query) => $query->where('is_active', true)->where('game', Game::Evo))
            ->where('status', WeekStatus::Voting)
            ->where('voting_closes_at', '>', $now->subSecond())
            ->orderBy('starts_at')
            ->orderBy('server_id')
            ->first();
    }
}
