<?php

declare(strict_types=1);

namespace App\Actions\Servers;

use App\Actions\Audit\RecordAudit;
use App\Enums\AccSessionType;
use App\Integration\Server\AccServerDriver;
use App\Integration\Server\Data\AccConfig;
use App\Integration\Server\Data\AccSession;
use App\Integration\Server\ServerDriver;
use App\Integration\Server\ServerDriverException;
use App\Integration\Server\ServerDriverManager;
use App\Models\Server;
use App\Models\ServerOverride;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ApplyAccOverride
{
    private const int LOCK_SECONDS = 300;

    public function __construct(
        private readonly ServerDriverManager $drivers,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(User $admin, Server $server, array $input): ServerOverrideResult
    {
        $lock = Cache::lock("server:{$server->id}:reconcile", self::LOCK_SECONDS);

        if (! $lock->get()) {
            return new ServerOverrideResult(ServerOverrideResult::BUSY);
        }

        try {
            return $this->apply($admin, $server, $input);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function apply(User $admin, Server $server, array $input): ServerOverrideResult
    {
        try {
            $driver = $this->drivers->for($server);
        } catch (ServerDriverException $exception) {
            return $this->failed($admin, $server, [], $exception->getMessage());
        }

        if (! $driver instanceof AccServerDriver || ! $driver instanceof ServerDriver) {
            return new ServerOverrideResult(ServerOverrideResult::FAILED, 'the server driver does not support ACC');
        }

        $plan = [];
        $startError = null;

        try {
            $config = $this->config($input, $this->password($driver, $input));
            $plan = $this->plan($config);
            $applied = $driver->applyAcc($config);

            if (! $applied->ok) {
                return $this->failed($admin, $server, $plan, $applied->message);
            }

            if (! $driver->status()->running) {
                $started = $driver->start();
                $startError = $started->ok ? null : $started->message;
            }
        } catch (ServerDriverException $exception) {
            return $this->failed($admin, $server, $plan, $exception->getMessage());
        }

        $override = $this->record($admin, $server, $plan, $startError);

        return $startError === null
            ? new ServerOverrideResult(ServerOverrideResult::APPLIED, null, $override)
            : new ServerOverrideResult(ServerOverrideResult::FAILED, $startError, $override);
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ServerDriverException
     */
    private function password(AccServerDriver&ServerDriver $driver, array $input): string
    {
        $typed = $input['password'] ?? null;

        if (is_string($typed) && $typed !== '') {
            return $typed;
        }

        return (bool) ($input['clear_password'] ?? false) ? '' : $driver->accConfig()->password;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function config(array $input, #[\SensitiveParameter] string $password): AccConfig
    {
        return new AccConfig(
            (string) $input['server_name'],
            $password,
            (string) $input['track'],
            (string) $input['car_group'],
            (int) $input['max_car_slots'],
            (int) $input['ambient_temp'],
            (float) $input['cloud_level'],
            (float) $input['rain'],
            (int) $input['weather_randomness'],
            (int) $input['pre_race_waiting_time_seconds'],
            (int) $input['session_over_time_seconds'],
            array_map(
                fn (array $session): AccSession => new AccSession(
                    AccSessionType::from((string) $session['session_type']),
                    (int) $session['session_duration_minutes'],
                    (int) $session['hour_of_day'],
                    (int) $session['day_of_weekend'],
                    (int) $session['time_multiplier'],
                ),
                array_values((array) $input['sessions']),
            ),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function plan(AccConfig $config): array
    {
        $form = $config->toForm();
        unset($form['password']);

        return ['game' => 'acc', 'password_set' => $config->password !== ''] + $form;
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function failed(User $admin, Server $server, array $plan, string $error): ServerOverrideResult
    {
        $this->recordAudit->handle($admin, 'server.override_failed', $server, null, ['plan' => $plan, 'error' => $error]);

        return new ServerOverrideResult(ServerOverrideResult::FAILED, $error);
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function record(User $admin, Server $server, array $plan, ?string $startError): ServerOverride
    {
        $now = now();

        [$override, $previous] = DB::transaction(function () use ($admin, $server, $plan, $now): array {
            $previous = ServerOverride::query()->where('server_id', $server->id)->whereNull('ended_at')->get();

            foreach ($previous as $old) {
                $old->forceFill(['ended_at' => $now])->save();
            }

            $override = ServerOverride::query()->create([
                'key' => (string) Str::uuid(),
                'server_id' => $server->id,
                'plan' => $plan,
                'created_by' => $admin->id,
            ]);

            return [$override, $previous];
        });

        $this->recordAudit->handle(
            $admin,
            'server.override_applied',
            $server,
            $previous->isEmpty() ? null : ['replaced_override_ids' => $previous->pluck('id')->all()],
            ['plan' => $plan, 'override_id' => $override->id, 'start_error' => $startError],
        );

        return $override;
    }
}
