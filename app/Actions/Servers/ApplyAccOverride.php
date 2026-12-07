<?php

declare(strict_types=1);

namespace App\Actions\Servers;

use App\Actions\Audit\RecordAudit;
use App\Enums\AccSessionType;
use App\Enums\ConfigApplicationStatus;
use App\Integration\Server\AccServerDriver;
use App\Integration\Server\Data\AccConfig;
use App\Integration\Server\Data\AccSession;
use App\Integration\Server\ServerDriver;
use App\Integration\Server\ServerDriverException;
use App\Integration\Server\ServerDriverManager;
use App\Models\Server;
use App\Models\ServerOverride;
use App\Models\User;
use App\Models\Week;
use App\Support\WeekCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ApplyAccOverride
{
    private const int LOCK_SECONDS = 300;

    public function __construct(
        private readonly ServerDriverManager $drivers,
        private readonly ApplyAccConfig $applyConfig,
        private readonly WeekCalendar $calendar,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(User $admin, Server $server, array $input, ?CarbonImmutable $now = null): ServerOverrideResult
    {
        $now ??= CarbonImmutable::now();
        $until = $this->until($input['until'] ?? null, $now);

        $lock = Cache::lock("server:{$server->id}:reconcile", self::LOCK_SECONDS);

        if (! $lock->get()) {
            return new ServerOverrideResult(ServerOverrideResult::BUSY);
        }

        try {
            return $this->apply($admin, $server, $input, $until, $now);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function apply(User $admin, Server $server, array $input, ?CarbonImmutable $until, CarbonImmutable $now): ServerOverrideResult
    {
        try {
            $driver = $this->drivers->for($server);
        } catch (ServerDriverException $exception) {
            return $this->failed($admin, $server, [], $until, $exception->getMessage());
        }

        if (! $driver instanceof AccServerDriver) {
            return new ServerOverrideResult(ServerOverrideResult::FAILED, 'the server driver does not support ACC');
        }

        try {
            $config = $this->config($input, $this->password($driver, $input));
        } catch (ServerDriverException $exception) {
            return $this->failed($admin, $server, [], $until, $exception->getMessage());
        }

        $plan = $this->plan($config);
        $week = $this->currentWeek($server, $now);
        $key = (string) Str::uuid();

        $application = $this->applyConfig->handle($server, $config, $week, "override:{$key}", false);

        if ($application->status !== ConfigApplicationStatus::Ok) {
            return $this->failed($admin, $server, $plan, $until, (string) $application->error);
        }

        $override = $this->record($admin, $server, $week, $key, $plan, $until, $now);

        return new ServerOverrideResult(ServerOverrideResult::APPLIED, null, $override);
    }

    private function until(mixed $value, CarbonImmutable $now): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        $until = CarbonImmutable::createFromFormat(ApplyServerOverride::UNTIL_FORMAT, (string) $value, (string) config('mvp.timezone'));

        if ($until === null || $until->lessThanOrEqualTo($now)) {
            throw ValidationException::withMessages(['until' => __('admin.override.errUntil')]);
        }

        return $until->setTimezone('UTC');
    }

    private function currentWeek(Server $server, CarbonImmutable $now): ?Week
    {
        return Week::query()
            ->where('server_id', $server->id)
            ->where('starts_at', $this->calendar->weekStartFor($now))
            ->first();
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
    private function failed(User $admin, Server $server, array $plan, ?CarbonImmutable $until, string $error): ServerOverrideResult
    {
        $this->recordAudit->handle($admin, 'server.override_failed', $server, null, ['until' => $until?->toIso8601String(), 'plan' => $plan, 'error' => $error]);

        return new ServerOverrideResult(ServerOverrideResult::FAILED, $error);
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function record(User $admin, Server $server, ?Week $week, string $key, array $plan, ?CarbonImmutable $until, CarbonImmutable $now): ServerOverride
    {
        [$override, $previous] = DB::transaction(function () use ($admin, $server, $week, $key, $plan, $until, $now): array {
            $previous = ServerOverride::query()->where('server_id', $server->id)->whereNull('ended_at')->get();

            foreach ($previous as $old) {
                $old->forceFill(['ended_at' => $now])->save();
            }

            $override = ServerOverride::query()->create([
                'key' => $key,
                'server_id' => $server->id,
                'week_id' => $week?->id,
                'plan' => $plan,
                'until' => $until,
                'created_by' => $admin->id,
            ]);

            return [$override, $previous];
        });

        $this->recordAudit->handle(
            $admin,
            'server.override_applied',
            $server,
            $previous->isEmpty() ? null : ['replaced_override_ids' => $previous->pluck('id')->all()],
            ['until' => $until?->toIso8601String(), 'plan' => $plan, 'override_id' => $override->id],
        );

        return $override;
    }
}
