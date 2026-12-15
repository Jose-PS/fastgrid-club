<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Servers\PollServer;
use App\Models\Server;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PollServers implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public int $uniqueFor = 120;

    public function handle(PollServer $pollServer): int
    {
        $polled = 0;

        Server::query()->where('is_active', true)->each(function (Server $server) use ($pollServer, &$polled): void {
            if ($pollServer->handle($server)) {
                $polled++;
            }
        });

        return $polled;
    }
}
