<?php

declare(strict_types=1);

namespace App\Actions\Proposals;

use App\Enums\WeekStatus;
use App\Models\Server;
use App\Models\Week;
use Carbon\CarbonImmutable;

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
}
