<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Servers\ReconcileServer;
use App\Enums\ReconcileResult;
use App\Jobs\ReconcileServers;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('servers:reconcile {server? : Slug of the server to reconcile}')]
#[Description('Apply the planned block configuration to every active server when it differs from the last applied one')]
class ServersReconcile extends Command
{
    public function handle(ReconcileServers $job, ReconcileServer $reconcile): int
    {
        $slug = $this->argument('server');

        $results = $job->handle($reconcile, is_string($slug) ? $slug : null);

        foreach ($results as $serverSlug => $result) {
            $this->line("{$serverSlug}: {$result->value}");

            if ($result === ReconcileResult::Failed) {
                $this->warn("{$serverSlug}: the configuration apply failed, it will be retried.");
            }
        }

        return self::SUCCESS;
    }
}
