<?php

declare(strict_types=1);

namespace App\Actions\Servers;

use App\Actions\Integration\RecordIntegrationFailure;
use App\Actions\Integration\RecordIntegrationSuccess;
use App\Enums\AccCarClass;
use App\Enums\AccSessionType;
use App\Enums\ConfigApplicationStatus;
use App\Enums\Game;
use App\Enums\IntegrationEventType;
use App\Enums\TrackMode;
use App\Integration\Server\AccServerDriver;
use App\Integration\Server\Data\AccConfig;
use App\Integration\Server\ServerDriver;
use App\Integration\Server\ServerDriverException;
use App\Integration\Server\ServerDriverManager;
use App\Models\ConfigApplication;
use App\Models\Server;
use App\Models\Track;
use App\Models\Week;
use Throwable;

class ApplyAccConfig
{
    private const int ERROR_LIMIT = 500;

    private const string UNEXPECTED_FAILURE = 'unexpected error while applying the config';

    public function __construct(
        private readonly ServerDriverManager $drivers,
        private readonly RecordIntegrationFailure $recordFailure,
        private readonly RecordIntegrationSuccess $recordSuccess,
    ) {}

    /** With $keepPassword the agent's current entry password replaces the one in $config. */
    public function handle(Server $server, AccConfig $config, ?Week $week, string $blockKey, bool $enforceNamePrefix = true, bool $keepPassword = false): ConfigApplication
    {
        $application = ConfigApplication::query()->create([
            'server_id' => $server->id,
            'week_id' => $week?->id,
            'block_key' => $blockKey,
            'block' => $this->block($config)->value,
            'attempt' => $this->nextAttempt($server, $blockKey),
            'status' => ConfigApplicationStatus::Pending,
            'snapshot' => $this->snapshotFor($config),
            'started_at' => now(),
        ]);

        $error = $this->validate($server, $config, $enforceNamePrefix) ?? $this->execute($server, $config, $keepPassword);

        return $this->finish($server, $application, $error);
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshotFor(AccConfig $config): array
    {
        $form = $config->toForm();
        unset($form['password']);

        // Round-trip through JSON so 0.0 compares equal to the 0 the jsonb column gives back.
        return (array) json_decode((string) json_encode(['game' => Game::Acc->value] + $form), true);
    }

    private function block(AccConfig $config): TrackMode
    {
        return $config->hasSession(AccSessionType::Qualifying) || $config->hasSession(AccSessionType::Race)
            ? TrackMode::RaceWeekend
            : TrackMode::Practice;
    }

    private function nextAttempt(Server $server, string $blockKey): int
    {
        $last = ConfigApplication::query()
            ->where('server_id', $server->id)
            ->where('block_key', $blockKey)
            ->max('attempt');

        return ((int) $last) + 1;
    }

    private function validate(Server $server, AccConfig $config, bool $enforceNamePrefix): ?string
    {
        $trackActive = Track::query()->ofGame(Game::Acc)->where('token', $config->track)->where('active', true)->exists();

        if (! $trackActive) {
            return 'invalid plan: the track does not exist or is inactive';
        }

        if (AccCarClass::tryFrom($config->carGroup) === null) {
            return 'invalid plan: unknown car group';
        }

        if (! $config->hasSession(AccSessionType::Practice) && ! $config->hasSession(AccSessionType::Qualifying)) {
            return 'invalid plan: the plan needs a practice or qualifying session';
        }

        $prefix = (string) $server->ingame_prefix;

        if ($enforceNamePrefix && $prefix !== '' && mb_stripos($config->serverName, $prefix) !== 0) {
            return 'invalid plan: the server name does not start with the in-game prefix';
        }

        return null;
    }

    private function execute(Server $server, AccConfig $config, bool $keepPassword): ?string
    {
        try {
            $driver = $this->drivers->for($server);

            if (! $driver instanceof AccServerDriver) {
                return 'the server driver does not support ACC';
            }

            if ($keepPassword) {
                $config = $config->withPassword($driver->accConfig()->password);
            }

            $applied = $driver->applyAcc($config);

            if (! $applied->ok) {
                return $applied->message;
            }

            return $this->ensureRunning($driver);
        } catch (ServerDriverException $exception) {
            return $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);

            return self::UNEXPECTED_FAILURE;
        }
    }

    private function ensureRunning(ServerDriver $driver): ?string
    {
        if ($driver->status()->running) {
            return null;
        }

        $started = $driver->start();

        return $started->ok ? null : $started->message;
    }

    private function finish(Server $server, ConfigApplication $application, ?string $error): ConfigApplication
    {
        if ($error === null) {
            $application->forceFill(['status' => ConfigApplicationStatus::Ok, 'finished_at' => now()])->save();
            $this->recordSuccess->handle($server, IntegrationEventType::ApplyFailed);

            return $application;
        }

        $error = mb_substr(trim($error), 0, self::ERROR_LIMIT);

        $application->forceFill([
            'status' => ConfigApplicationStatus::Failed,
            'error' => $error,
            'finished_at' => now(),
        ])->save();

        $this->recordFailure->handle($server, IntegrationEventType::ApplyFailed, $error);

        return $application;
    }
}
