<?php

declare(strict_types=1);

use App\Enums\RaceDurationType;
use App\Models\ScheduleSegment;
use App\Models\ScheduleVersion;
use App\Models\Server;
use App\Support\WeekCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

function scheduleServerMigration(): object
{
    return require database_path('migrations/2026_12_07_154323_add_server_id_to_schedule_versions_table.php');
}

test('the migration assigns the existing versions to the main server without changing their window keys', function () {
    $main = Server::factory()->create(['slug' => 'main']);
    $acc = Server::query()->where('slug', 'acc')->sole();
    $instant = CarbonImmutable::parse('2026-11-14 18:30', 'Europe/Madrid');
    $keyBefore = (new WeekCalendar)->scheduleWindowAt($main, $instant)?->key;
    $versionIds = ScheduleVersion::query()->orderBy('id')->pluck('id')->all();

    $migration = scheduleServerMigration();
    $migration->down();
    $migration->up();

    expect(ScheduleVersion::query()->orderBy('id')->pluck('id')->all())->toBe($versionIds)
        ->and(ScheduleVersion::query()->pluck('server_id')->unique()->values()->all())->toBe([$main->id])
        ->and($keyBefore)->toStartWith('2026-W46:v')
        ->and((new WeekCalendar)->scheduleWindowAt($main, $instant)?->key)->toBe($keyBefore)
        ->and((new WeekCalendar)->scheduleWindows($acc, $instant))->toBe([]);
});

test('without a main server the migration drops the versions it cannot assign', function () {
    Server::factory()->create(['slug' => 'evo-2']);

    $migration = scheduleServerMigration();
    $migration->down();
    $migration->up();

    expect(ScheduleVersion::query()->count())->toBe(0)
        ->and(ScheduleSegment::query()->count())->toBe(0);
});

test('segments are ordered by weekday and start time', function () {
    $version = ScheduleVersion::factory()->create();
    ScheduleSegment::factory()->for($version, 'version')->create(['weekday' => 3, 'starts_at' => '10:00']);
    ScheduleSegment::factory()->for($version, 'version')->create(['weekday' => 1, 'starts_at' => '20:00']);
    ScheduleSegment::factory()->for($version, 'version')->create(['weekday' => 1, 'starts_at' => '08:00']);

    $order = $version->segments->map(fn (ScheduleSegment $s) => $s->weekday.'@'.substr($s->starts_at, 0, 5))->all();

    expect($order)->toBe(['1@08:00', '1@20:00', '3@10:00']);
});

test('activeAt returns the initial version before any later version', function () {
    $server = Server::factory()->create();
    $initial = ScheduleVersion::query()->where('server_id', $server->id)->sole();

    expect(ScheduleVersion::activeAt($server, Carbon::parse('2026-06-01 12:00', 'Europe/Madrid'))?->id)->toBe($initial->id)
        ->and(ScheduleVersion::activeAt($server, Carbon::parse('2025-01-01', 'Europe/Madrid')))->toBeNull();
});

test('activeAt ignores future versions and versions of other servers', function () {
    $server = Server::factory()->create();
    $initial = ScheduleVersion::query()->where('server_id', $server->id)->sole();
    $future = ScheduleVersion::factory()->create(['server_id' => $server->id, 'effective_from' => Carbon::parse('2027-03-01 00:00', 'Europe/Madrid')]);
    $later = ScheduleVersion::factory()->create(['server_id' => $server->id, 'effective_from' => Carbon::parse('2027-06-01 00:00', 'Europe/Madrid')]);
    ScheduleVersion::factory()->create(['effective_from' => Carbon::parse('2027-04-01 00:00', 'Europe/Madrid')]);

    expect(ScheduleVersion::activeAt($server, Carbon::parse('2027-02-28 23:59', 'Europe/Madrid'))->id)->toBe($initial->id)
        ->and(ScheduleVersion::activeAt($server, Carbon::parse('2027-04-02 00:00', 'Europe/Madrid'))->id)->toBe($future->id)
        ->and(ScheduleVersion::activeAt($server, Carbon::parse('2027-06-01 00:00', 'Europe/Madrid'))->id)->toBe($later->id);
});

test('activeAt breaks ties on the same effective date with the higher id', function () {
    $server = Server::factory()->create();
    $date = Carbon::parse('2027-03-01 00:00', 'Europe/Madrid');
    ScheduleVersion::factory()->create(['server_id' => $server->id, 'effective_from' => $date]);
    $second = ScheduleVersion::factory()->create(['server_id' => $server->id, 'effective_from' => $date]);

    expect(ScheduleVersion::activeAt($server, $date->copy()->addDay())->id)->toBe($second->id);
});

test('the race duration type is cast to the enum', function () {
    $segment = ScheduleSegment::factory()->create(['race_duration_type' => 'laps', 'race_laps' => 5]);

    expect($segment->fresh()->race_duration_type)->toBe(RaceDurationType::Laps)
        ->and($segment->fresh()->race_laps)->toBe(5);

    $segment->update(['race_duration_type' => RaceDurationType::Time]);

    expect($segment->fresh()->getRawOriginal('race_duration_type'))->toBe('time');
});

test('deleting a version deletes its segments', function () {
    $version = ScheduleVersion::factory()->create();
    ScheduleSegment::factory()->for($version, 'version')->count(2)->sequence(['starts_at' => '00:00'], ['starts_at' => '06:00'])->create();
    $other = ScheduleSegment::factory()->create();

    $version->delete();

    expect(ScheduleSegment::query()->where('schedule_version_id', $version->id)->count())->toBe(0)
        ->and(ScheduleSegment::query()->whereKey($other->id)->exists())->toBeTrue();
});
