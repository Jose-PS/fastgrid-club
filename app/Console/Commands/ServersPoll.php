<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Servers\PollServer;
use App\Jobs\PollServers;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('servers:poll')]
#[Description('Poll every active server and store its snapshot')]
class ServersPoll extends Command
{
    public function handle(PollServers $job, PollServer $pollServer): int
    {
        $polled = $job->handle($pollServer);

        $this->info("Servers polled: {$polled}.");

        return self::SUCCESS;
    }
}
