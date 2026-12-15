<?php

declare(strict_types=1);

namespace App\Actions\Servers;

use App\Enums\Game;
use App\Integration\Server\ServerDriverException;
use App\Integration\Server\ServerDriverManager;
use App\Models\BestLap;
use App\Models\Car;
use App\Models\Driver;
use App\Models\Server;
use App\Support\ChatBot;
use App\Support\PublicStatus;
use App\Support\WelcomeMessage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class WelcomeDriver
{
    public const MAX_AGE_MINUTES = 3;

    public const REPEAT_SECONDS = 60;

    public function __construct(
        private readonly ServerDriverManager $drivers,
        private readonly PublicStatus $publicStatus,
        private readonly ChatBot $chatBot,
    ) {}

    public static function lockKey(Server $server, string $steamId): string
    {
        return "server:{$server->id}:welcome:{$steamId}";
    }

    public function accepts(Server $server, string $steamId, CarbonImmutable $joinedAt, CarbonImmutable $now): bool
    {
        $botSteamId = $this->chatBot->steamId();

        return $server->game === Game::Evo
            && $botSteamId !== null
            && $steamId !== $botSteamId
            && $joinedAt->greaterThanOrEqualTo($now->subMinutes(self::MAX_AGE_MINUTES));
    }

    public function handle(Server $server, string $steamId, ?string $carRuntimeName, CarbonImmutable $joinedAt): void
    {
        $now = CarbonImmutable::now();

        if (! $this->accepts($server, $steamId, $joinedAt, $now)) {
            return;
        }

        $message = $this->message($server, $steamId, $carRuntimeName, $now)->text();

        if (! Cache::add(self::lockKey($server, $steamId), true, $now->addSeconds(self::REPEAT_SECONDS))) {
            return;
        }

        try {
            $result = $this->drivers->for($server)->sendChat($message);
            $error = $result->ok ? null : $result->message;
        } catch (ServerDriverException $exception) {
            $error = $exception->getMessage();
        }

        if ($error !== null) {
            Log::warning('Welcome message not sent', ['server_id' => $server->id, 'error' => $error]);
        }
    }

    private function message(Server $server, string $steamId, ?string $carRuntimeName, CarbonImmutable $now): WelcomeMessage
    {
        $driver = Driver::query()->where('steam_id', $steamId)->first();
        $week = $this->publicStatus->currentWeek($server, $now, withCars: true);

        // Several catalog variants share one runtime name and the log cannot tell them apart.
        $cars = $carRuntimeName === null
            ? new Collection
            : Car::query()->ofGame(Game::Evo)->where('runtime_name', $carRuntimeName)->orderBy('id')->get();

        if ($week === null || ! $this->publicStatus->isConfigured($week) || $cars->isEmpty()) {
            return new WelcomeMessage($driver?->last_name);
        }

        $laps = BestLap::query()
            ->where('track_id', $week->track->paired_track_id ?? $week->track->id)
            ->whereIn('car_id', $cars->modelKeys())
            ->orderBy('lap_ms')
            ->orderBy('achieved_at')
            ->orderBy('id');

        $record = (clone $laps)->with('driver.user')->first();
        $best = $driver === null ? null : (clone $laps)->where('driver_id', $driver->id)->first();

        return new WelcomeMessage(
            driver: $driver?->last_name,
            car: ($week->cars->sortBy('id')->firstWhere('runtime_name', $carRuntimeName) ?? $cars->first())->display_name,
            track: $week->track->display,
            recordMs: $record?->lap_ms,
            holder: $record === null || $this->isHidden($record->driver) ? null : $record->driver->last_name,
            holdsRecord: $record !== null && $record->driver_id === $driver?->id,
            bestMs: $best?->lap_ms,
        );
    }

    private function isHidden(Driver $driver): bool
    {
        return $driver->hidden || $driver->user?->show_in_rankings === false;
    }
}
