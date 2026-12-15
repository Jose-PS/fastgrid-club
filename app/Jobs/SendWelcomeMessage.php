<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Servers\WelcomeDriver;
use App\Models\Server;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendWelcomeMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(
        public int $serverId,
        public string $steamId,
        public ?string $carRuntimeName,
        public CarbonImmutable $joinedAt,
    ) {}

    public function handle(WelcomeDriver $welcome): void
    {
        $server = Server::query()->find($this->serverId);

        if ($server !== null) {
            $welcome->handle($server, $this->steamId, $this->carRuntimeName, $this->joinedAt);
        }
    }
}
