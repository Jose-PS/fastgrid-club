<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Server;
use App\Models\ServerOverride;
use App\Models\Track;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Integration/AccHelpers.php';

const TYPED_PASSWORD = 'typed-entry-pass-77';

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->acc = accServer();
    Track::factory()->acc()->create(['token' => 'monza', 'display' => 'Monza']);
    Track::factory()->acc()->create(['token' => 'kyalami', 'display' => 'Kyalami', 'is_dlc' => true]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function accPayload(array $overrides = []): array
{
    return array_replace([
        'server_name' => 'FastGrid ACC',
        'password' => TYPED_PASSWORD,
        'track' => 'monza',
        'car_group' => 'GT3',
        'max_car_slots' => 30,
        'ambient_temp' => 22,
        'cloud_level' => 0.1,
        'rain' => 0,
        'weather_randomness' => 1,
        'pre_race_waiting_time_seconds' => 80,
        'session_over_time_seconds' => 180,
        'sessions' => [
            ['hour_of_day' => 10, 'day_of_weekend' => 1, 'time_multiplier' => 1, 'session_type' => 'P', 'session_duration_minutes' => 20],
            ['hour_of_day' => 14, 'day_of_weekend' => 3, 'time_multiplier' => 2, 'session_type' => 'R', 'session_duration_minutes' => 30],
        ],
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $payload
 */
function postAcc(mixed $test, array $payload): TestResponse
{
    return $test->actingAs($test->admin)->post(route('admin.override.acc.store', $test->acc), $payload);
}

/**
 * @return array<string, mixed>
 */
function applyBody(): array
{
    $sent = Http::recorded(fn (Request $request): bool => $request->url() === ACC_URL.'/api/server/apply');

    return $sent->isEmpty() ? [] : $sent->first()[0]->data();
}

it('rejects values outside the agent ranges', function (string $field, mixed $value) {
    accFake();

    postAcc($this, accPayload([$field => $value]))->assertSessionHasErrors($field);

    expect(ServerOverride::query()->count())->toBe(0);
    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/api/server/apply'));
})->with([
    'slots above 110' => ['max_car_slots', 111],
    'slots zero' => ['max_car_slots', 0],
    'temperature above 50' => ['ambient_temp', 51],
    'clouds above 1' => ['cloud_level', 1.1],
    'rain below 0' => ['rain', -0.1],
    'randomness above 7' => ['weather_randomness', 8],
    'pre-race wait below 30' => ['pre_race_waiting_time_seconds', 29],
    'over time below 10' => ['session_over_time_seconds', 9],
    'unknown category' => ['car_group', 'GT5'],
    'unknown circuit' => ['track', 'nowhere'],
]);

it('accepts the boundary values', function () {
    accFake();

    postAcc($this, accPayload(['max_car_slots' => 110, 'ambient_temp' => 0, 'cloud_level' => 1, 'rain' => 1, 'weather_randomness' => 7, 'pre_race_waiting_time_seconds' => 30, 'session_over_time_seconds' => 10]))
        ->assertSessionHasNoErrors();
});

it('validates the session list', function (array $sessions, string $errorKey) {
    accFake();

    postAcc($this, accPayload(['sessions' => $sessions]))->assertSessionHasErrors($errorKey);
})->with(function (): array {
    $session = ['hour_of_day' => 10, 'day_of_weekend' => 1, 'time_multiplier' => 1, 'session_type' => 'P', 'session_duration_minutes' => 20];

    return [
        'no sessions' => [[], 'sessions'],
        'eleven sessions' => [array_fill(0, 11, $session), 'sessions'],
        'race only' => [[array_replace($session, ['session_type' => 'R'])], 'sessions'],
        'multiplier above 24' => [[array_replace($session, ['time_multiplier' => 25])], 'sessions.0.time_multiplier'],
        'duration above 1440' => [[array_replace($session, ['session_duration_minutes' => 1441])], 'sessions.0.session_duration_minutes'],
        'unknown type' => [[array_replace($session, ['session_type' => 'X'])], 'sessions.0.session_type'],
    ];
});

it('applies the config to the agent and starts the server when it is stopped', function () {
    accFake(['GET /api/server/status' => Http::response(['running' => false, 'state' => 'stopped']), 'POST /api/server/start' => Http::response(['ok' => true])]);

    postAcc($this, accPayload())->assertRedirect(route('admin.override.show', ['server' => 'acc']));

    $form = applyBody()['form'];

    expect($form['track'])->toBe('monza')
        ->and($form['password'])->toBe(TYPED_PASSWORD)
        ->and($form['sessions'][1]['sessionType'])->toBe('R');
    Http::assertSent(fn (Request $request): bool => $request->url() === ACC_URL.'/api/server/start');
    expect(ServerOverride::query()->where('server_id', $this->acc->id)->count())->toBe(1);
});

it('does not start a server that is already running', function () {
    accFake();

    postAcc($this, accPayload())->assertSessionHasNoErrors();

    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/api/server/start'));
});

it('never stores the entry password in the override or the audit log', function () {
    accFake();

    postAcc($this, accPayload());

    $stored = json_encode([ServerOverride::query()->get()->toArray(), AuditLog::query()->get()->toArray()]);

    expect($stored)->not->toContain(TYPED_PASSWORD)
        ->and(ServerOverride::query()->sole()->plan['password_set'])->toBeTrue()
        ->and(ServerOverride::query()->sole()->plan)->not->toHaveKey('password')
        ->and(AuditLog::query()->where('action', 'server.override_applied')->exists())->toBeTrue();
});

it('keeps the current password when the field is left empty', function () {
    accFake();

    postAcc($this, accPayload(['password' => '']));

    expect(applyBody()['form']['password'])->toBe('entry-secret-123')
        ->and(ServerOverride::query()->sole()->plan['password_set'])->toBeTrue();
});

it('opens the server when the password is cleared on request', function () {
    accFake();

    postAcc($this, accPayload(['password' => '', 'clear_password' => true]));

    expect(applyBody()['form']['password'])->toBe('')
        ->and(ServerOverride::query()->sole()->plan['password_set'])->toBeFalse();
});

it('shows the agent error in the form without recording an override', function () {
    accFake(['POST /api/server/apply' => Http::response(['error' => 'track not allowed'], 400)]);

    postAcc($this, accPayload())->assertSessionHasErrors('agent');

    expect(ServerOverride::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'server.override_failed')->exists())->toBeTrue();
});

it('picks the acc tab with ?server=acc and keeps evo by default', function () {
    accFake();
    Server::factory()->create(['slug' => 'main', 'is_active' => true]);

    $this->actingAs($this->admin)->get(route('admin.override.show', ['server' => 'acc']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/server-override')
            ->where('serverTabs.selected', 'acc')
            ->where('acc.form.track', 'monza')
            ->where('acc.form.password', '')
            ->where('acc.form.password_set', true)
            ->has('acc.options.tracks', 2));

    $this->actingAs($this->admin)->get(route('admin.override.show'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('serverTabs.selected', 'main')
            ->where('acc', null)
            ->has('options.tracks'));
});

it('falls back to the defaults when the agent does not answer', function () {
    Http::preventStrayRequests();
    Http::fake(fn () => Http::response([], 500));

    $this->actingAs($this->admin)->get(route('admin.override.show', ['server' => 'acc']))
        ->assertInertia(fn (Assert $page) => $page
            ->whereNot('acc.configError', null)
            ->where('acc.form.car_group', 'GT3')
            ->where('acc.form.password_set', false));
});

it('shows the acc status on the servers tab and lists inactive servers in the tabs', function () {
    accFake();

    $this->actingAs($this->admin)->get(route('admin.servers.index', ['server' => 'acc']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('server', null)
            ->where('acc.running', true)
            ->where('acc.players', 1)
            ->where('serverTabs.items.0.is_active', false));
});

it('syncs the acc circuits from the catalog tab', function () {
    accFake();

    $this->actingAs($this->admin)->post(route('admin.catalog.sync', ['server' => 'acc']))->assertSessionHasNoErrors();

    expect(Track::query()->where('token', 'kyalami')->value('is_dlc'))->toBeTrue();

    $this->actingAs($this->admin)->get(route('admin.catalog.index', ['server' => 'acc']))
        ->assertInertia(fn (Assert $page) => $page->where('acc.tracks.0.token', 'kyalami')->missing('tracks'));
});

it('rejects an until that is malformed or not in the future', function (string $until) {
    accFake();

    postAcc($this, accPayload(['until' => $until]))->assertSessionHasErrors('until');

    expect(ServerOverride::query()->count())->toBe(0);
    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/api/server/apply'));
})->with([
    'malformed' => ['10/11/2026 19:00'],
    'in the past' => [now('Europe/Madrid')->subMinute()->format('Y-m-d\TH:i')],
]);

it('stores the until and cutting the override ends it', function () {
    accFake();
    $until = now('Europe/Madrid')->addDay()->startOfMinute();

    postAcc($this, accPayload(['until' => $until->format('Y-m-d\TH:i')]))->assertSessionHasNoErrors();

    expect(ServerOverride::query()->sole()->until?->equalTo($until))->toBeTrue();

    $this->actingAs($this->admin)->delete(route('admin.override.acc.destroy', $this->acc))
        ->assertRedirect(route('admin.override.show', ['server' => 'acc']));

    expect(ServerOverride::query()->sole()->ended_at)->not->toBeNull();
});
