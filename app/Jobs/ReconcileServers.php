<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Servers\ReconcileServer;
use App\Enums\ReconcileResult;
use App\Models\Server;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ReconcileServers implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 240;

    public int $uniqueFor = 300;

    /**
     * @return array<string, ReconcileResult>
     */
    public function handle(ReconcileServer $reconcile, ?string $slug = null): array
    {
        $servers = Server::query()
            ->where('is_active', true)
            ->withWeeklyPlan()
            ->when($slug !== null && $slug !== '', fn ($query) => $query->where('slug', $slug))
            ->get();

        $results = [];

        foreach ($servers as $server) {
            $results[$server->slug] = $reconcile->handle($server);
        }

        return $results;
    }
}
