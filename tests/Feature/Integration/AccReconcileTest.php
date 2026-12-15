<?php

declare(strict_types=1);

use App\Actions\Servers\BuildAccConfigPlan;
use App\Actions\Servers\ReconcileServer;
use App\Enums\AccCarClass;
use App\Enums\ConfigApplicationStatus;
use App\Enums\ConfigSource;
use App\Enums\ReconcileResult;
use App\Enums\WeatherType;
use App\Enums\WeekStatus;
use App\Integration\Server\Data\AccConfig;
use App\Integration\Server\Data\AccSession;
use App\Models\ConfigApplication;
use App\Models\ScheduleSegment;
use App\Models\ScheduleVersion;
use App\Models\ServerOverride;
use App\Models\Track;
use App\Models\User;
use App\Models\Week;
use App\Support\ScheduleWindow;
use App\Support\WeekCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/AccHelpers.php';

function accMadrid(string $time): CarbonImmutable
{
    return CarbonImmutable::parse($time, 'Europe/Madrid')->setTimezone('UTC');
}

/**
 * @param  array<string, mixed>  $overrides
 */
function accWindow(array $overrides = []): ScheduleWindow
{
    $values = array_replace([
        'practiceMinutes' => 60,
        'qualifyingMinutes' => 15,
        'raceMinutes' => 30,
        'startHour' => 14,
        'weather' => WeatherType::Rain,
    ], $overrides);

    $starts = accMadrid('2026-11-10 18:00');

    return new ScheduleWindow(
        accMadrid('2026-11-09 00:00'),
        $starts,
        $starts->addHours(6),
        'test-window',
        1,
        $values['practiceMinutes'],
        $values['qualifyingMinutes'],
        null,
        $values['raceMinutes'],
        null,
        $values['startHour'],
        $values['weather'],
    );
}

function accPlanFor(Week $week, ScheduleWindow $window): ?AccConfig
{
    return app(BuildAccConfigPlan::class)->handle(test()->server, $week->fresh(['track']), $window);
}

/**
 * @return list<array<string, mixed>>
 */
function accAppliedForms(): array
{
    return Http::recorded(fn (Request $request): bool => $request->url() === ACC_URL.'/api/server/apply')
        ->map(fn (array $pair): array => $pair[0]->data()['form'])
        ->values()
        ->all();
}

function accReconcileAt(string $time): ReconcileResult
{
    $now = accMadrid($time);
    CarbonImmutable::setTestNow($now);

    return app(ReconcileServer::class)->handle(test()->server->fresh(), $now);
}

beforeEach(function () {
    $this->server = accServer();
    $this->server->update(['is_active' => true, 'planning_paused' => false, 'max_players' => 30, 'ingame_prefix' => 'FastGrid']);
    $this->track = Track::factory()->acc()->create(['token' => 'monza', 'display' => 'Monza', 'max_pit_slot' => 60]);
    $this->week = Week::factory()->for($this->server)->startingAt(accMadrid('2026-11-09 00:00'))->status(WeekStatus::Scheduled)->create([
        'track_id' => $this->track->id,
        'category' => AccCarClass::Gt3,
        'max_players' => 24,
        'config_source' => ConfigSource::Proposal,
        'resolved_at' => accMadrid('2026-11-08 00:00'),
    ]);

    $version = ScheduleVersion::factory()->create(['server_id' => $this->server->id, 'effective_from' => accMadrid('2026-11-01 00:00')]);

    foreach (range(1, 7) as $weekday) {
        ScheduleSegment::factory()->create(['schedule_version_id' => $version->id, 'weekday' => $weekday, 'starts_at' => '00:00', 'practice_minutes' => 120, 'start_hour' => 10]);
    }

    ScheduleSegment::factory()->create([
        'schedule_version_id' => $version->id,
        'weekday' => 2,
        'starts_at' => '18:00',
        'practice_minutes' => 60,
        'qualifying_minutes' => 15,
        'race_duration_type' => 'time',
        'race_minutes' => 30,
        'start_hour' => 14,
        'weather' => WeatherType::Rain,
    ]);

    app(WeekCalendar::class)->forgetSchedule($this->server);
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

test('the weekly plan turns the window into an open acc event with one session per duration', function () {
    $config = accPlanFor($this->week, accWindow());

    expect($config)->not->toBeNull()
        ->and($config->serverName)->toBe('FastGrid | GT3 @ Monza | Vote next track: fastgrid.club')
        ->and($config->password)->toBe('')
        ->and($config->track)->toBe('monza')
        ->and($config->carGroup)->toBe('GT3')
        ->and($config->maxCarSlots)->toBe(24)
        ->and($config->ambientTemp)->toBe(22)
        ->and($config->weatherRandomness)->toBe(0)
        ->and(array_map(fn (AccSession $session): array => $session->toForm(), $config->sessions))->toBe([
            ['hourOfDay' => 14, 'dayOfWeekend' => 1, 'timeMultiplier' => 1, 'sessionType' => 'P', 'sessionDurationMinutes' => 60],
            ['hourOfDay' => 14, 'dayOfWeekend' => 2, 'timeMultiplier' => 1, 'sessionType' => 'Q', 'sessionDurationMinutes' => 15],
            ['hourOfDay' => 14, 'dayOfWeekend' => 3, 'timeMultiplier' => 1, 'sessionType' => 'R', 'sessionDurationMinutes' => 30],
        ]);
});

test('the weekly plan only lists the sessions the window has', function (array $window, ?array $types) {
    $config = accPlanFor($this->week, accWindow($window));

    expect($config === null ? null : array_map(fn (AccSession $session): string => $session->sessionType->value, $config->sessions))->toBe($types);
})->with([
    'practice only' => [['qualifyingMinutes' => null, 'raceMinutes' => null], ['P']],
    'no qualifying' => [['qualifyingMinutes' => null], ['P', 'R']],
    'race only' => [['practiceMinutes' => null, 'qualifyingMinutes' => null], null],
    'no sessions' => [['practiceMinutes' => null, 'qualifyingMinutes' => null, 'raceMinutes' => null], null],
]);

test('the weekly plan maps the schedule weather to acc clouds and rain', function (WeatherType $weather, float $clouds, float $rain) {
    $config = accPlanFor($this->week, accWindow(['weather' => $weather]));

    expect([$config->cloudLevel, $config->rain])->toBe([$clouds, $rain]);
})->with([
    [WeatherType::Clear, 0.0, 0.0],
    [WeatherType::ScatteredClouds, 0.2, 0.0],
    [WeatherType::BrokenClouds, 0.4, 0.0],
    [WeatherType::Overcast, 0.7, 0.0],
    [WeatherType::Drizzle, 0.7, 0.15],
    [WeatherType::Rain, 0.8, 0.4],
    [WeatherType::HeavyRain, 0.9, 0.7],
    [WeatherType::Damp, 0.6, 0.05],
]);

test('there is no plan without a circuit or a category', function (array $attributes) {
    $this->week->update($attributes);

    expect(accPlanFor($this->week, accWindow()))->toBeNull();
})->with([
    'no circuit' => [['track_id' => null]],
    'no category' => [['category' => null]],
]);

test('reconcile applies the acc plan when the window changes and not again while it is up to date', function () {
    accFake();

    expect(accReconcileAt('2026-11-10 17:59'))->toBe(ReconcileResult::Applied)
        ->and(accReconcileAt('2026-11-10 17:59:40'))->toBe(ReconcileResult::UpToDate)
        ->and(accReconcileAt('2026-11-10 18:00'))->toBe(ReconcileResult::Applied)
        ->and(accReconcileAt('2026-11-10 18:05'))->toBe(ReconcileResult::UpToDate);

    $forms = accAppliedForms();
    $last = ConfigApplication::query()->latest('id')->first();

    expect($forms)->toHaveCount(2)
        ->and(array_column($forms[0]['sessions'], 'sessionType'))->toBe(['P'])
        ->and(array_column($forms[1]['sessions'], 'sessionType'))->toBe(['P', 'Q', 'R'])
        ->and($forms[1]['password'])->toBe('')
        ->and([$forms[1]['cloudLevel'], $forms[1]['rain']])->toBe([0.8, 0.4])
        ->and($last->block)->toBe('race_weekend')
        ->and($last->week_id)->toBe($this->week->id)
        ->and($last->snapshot)->not->toHaveKey('password');
});

test('reconcile backs off after a failed acc apply and retries later', function () {
    accFake(['POST /api/server/apply' => Http::response(['error' => 'track not allowed'], 400)]);

    expect(accReconcileAt('2026-11-10 12:00'))->toBe(ReconcileResult::Failed)
        ->and(accReconcileAt('2026-11-10 12:00:30'))->toBe(ReconcileResult::Waiting)
        ->and(accReconcileAt('2026-11-10 12:01'))->toBe(ReconcileResult::Failed)
        ->and(accAppliedForms())->toHaveCount(2)
        ->and(ConfigApplication::query()->where('status', ConfigApplicationStatus::Failed)->count())->toBe(2);
});

test('an inactive circuit fails the acc apply without reaching the agent', function () {
    accFake();
    $this->track->update(['active' => false]);

    expect(accReconcileAt('2026-11-10 12:00'))->toBe(ReconcileResult::Failed)
        ->and(accAppliedForms())->toBe([])
        ->and(ConfigApplication::query()->sole()->error)->toContain('track');
});

test('reconcile keeps an active acc override and goes back to the plan when it expires', function () {
    accFake();
    $admin = User::factory()->admin()->create();
    CarbonImmutable::setTestNow(accMadrid('2026-11-10 12:00'));

    $this->actingAs($admin)->post(route('admin.override.acc.store', $this->server), [
        'server_name' => 'FastGrid test',
        'password' => '',
        'track' => 'monza',
        'car_group' => 'GT4',
        'max_car_slots' => 20,
        'ambient_temp' => 20,
        'cloud_level' => 0.1,
        'rain' => 0,
        'weather_randomness' => 2,
        'pre_race_waiting_time_seconds' => 80,
        'session_over_time_seconds' => 180,
        'sessions' => [['hour_of_day' => 10, 'day_of_weekend' => 1, 'time_multiplier' => 1, 'session_type' => 'P', 'session_duration_minutes' => 20]],
        'until' => '2026-11-10T19:00',
    ])->assertSessionHasNoErrors();

    $override = ServerOverride::query()->sole();

    expect($override->until?->toIso8601String())->toBe('2026-11-10T18:00:00+00:00')
        ->and(accReconcileAt('2026-11-10 18:30'))->toBe(ReconcileResult::UpToDate)
        ->and(accAppliedForms())->toHaveCount(1)
        ->and(accReconcileAt('2026-11-10 19:00'))->toBe(ReconcileResult::Applied);

    $forms = accAppliedForms();

    expect($forms)->toHaveCount(2)
        ->and($forms[1]['carGroup'])->toBe('GT3')
        ->and(array_column($forms[1]['sessions'], 'sessionType'))->toBe(['P', 'Q', 'R']);
});

test('reconcile reapplies a failed acc override keeping the agent password', function () {
    accFake();
    $override = ServerOverride::factory()->create([
        'server_id' => $this->server->id,
        'plan' => ['game' => 'acc', 'password_set' => true] + array_diff_key(accForm(), ['password' => true]),
    ]);

    expect(accReconcileAt('2026-11-10 12:00'))->toBe(ReconcileResult::Applied)
        ->and(accAppliedForms()[0]['password'])->toBe('entry-secret-123')
        ->and(accAppliedForms()[0]['carGroup'])->toBe('GT3')
        ->and(ConfigApplication::query()->sole()->block_key)->toBe($override->blockKey())
        ->and(accReconcileAt('2026-11-10 12:05'))->toBe(ReconcileResult::UpToDate);
});
