<?php

declare(strict_types=1);

namespace App\Support;

use App\Integration\Server\ServerDriverManager;
use App\Models\Server;
use App\Models\ServerOverride;
use Throwable;

final class AccServerStatus
{
    public function __construct(private readonly ServerDriverManager $drivers) {}

    /**
     * @return array{id: int, slug: string, name: string, is_active: bool, running: bool|null, state: string|null, players: int|null, last_exit_code: int|null, error: string|null, last_applied: array{at: string|null, by: string|null}|null}
     */
    public function handle(Server $server): array
    {
        $state = ['running' => null, 'state' => null, 'players' => null, 'last_exit_code' => null, 'error' => null];

        try {
            $driver = $this->drivers->for($server);
            $status = $driver->status();
            $state = [
                'running' => $status->running,
                'state' => $status->state,
                'players' => $status->running ? $driver->live()->players : null,
                'last_exit_code' => $status->lastExitCode,
                'error' => null,
            ];
        } catch (Throwable $exception) {
            $state['error'] = $exception->getMessage();
        }

        return [
            'id' => $server->id,
            'slug' => $server->slug,
            'name' => $server->name,
            'is_active' => $server->is_active,
            ...$state,
            'last_applied' => $this->lastApplied($server),
        ];
    }

    /**
     * @return array{at: string|null, by: string|null}|null
     */
    private function lastApplied(Server $server): ?array
    {
        $override = ServerOverride::query()->where('server_id', $server->id)->with('creator:id,name')->orderByDesc('id')->first();

        return $override === null ? null : ['at' => $override->created_at?->toIso8601String(), 'by' => $override->creator?->name];
    }
}
