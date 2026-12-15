<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Servers\IngestServerLogs;
use App\Models\Server;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class IngestServerLogsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public int $uniqueFor = 120;

    public function handle(IngestServerLogs $ingest): int
    {
        $ingested = 0;

        foreach (Server::query()->where('is_active', true)->withLogIngest()->get() as $server) {
            if ($ingest->handle($server)) {
                $ingested++;
            }
        }

        return $ingested;
    }
}
