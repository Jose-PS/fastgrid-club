<?php

declare(strict_types=1);

use App\Actions\Servers\PollServer;
use App\Enums\HeartbeatSource;
use App\Jobs\EnsureWeeksJob;
use App\Jobs\IngestServerLogsJob;
use App\Jobs\PollServers;
use App\Jobs\ReconcileServers;
use App\Models\Server;
use App\Support\Heartbeats;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;

function scheduledEvent(string $description): mixed
{
    return collect(app(Schedule::class)->events())->first(fn ($event) => $event->description === $description);
}

dataset('frequent scheduled jobs', [
    'servers:poll' => [PollServers::class, 120],
    'servers:ingest-logs' => [IngestServerLogsJob::class, 120],
    'servers:reconcile' => [ReconcileServers::class, 300],
    'weeks:ensure' => [EnsureWeeksJob::class, 300],
]);

test('frequent scheduled jobs are unique, expire their lock quickly and time out before it', function (string $job, int $uniqueFor) {
    $instance = new $job;

    expect($instance)->toBeInstanceOf(ShouldQueue::class)
        ->and($instance)->toBeInstanceOf(ShouldBeUnique::class)
        ->and($instance->uniqueFor)->toBe($uniqueFor)
        ->and($instance->tries)->toBe(1)
        ->and($instance->timeout)->toBeLessThan($uniqueFor);
})->with('frequent scheduled jobs');

test('frequent tasks are scheduled as queued jobs', function (string $job) {
    expect(scheduledEvent($job))->toBeInstanceOf(CallbackEvent::class);
})->with([
    PollServers::class,
    IngestServerLogsJob::class,
    ReconcileServers::class,
    EnsureWeeksJob::class,
]);

test('the log ingest runs every five seconds', function () {
    expect(scheduledEvent(IngestServerLogsJob::class)->repeatSeconds)->toBe(5);
});

test('the scheduler heartbeat runs inside the schedule process and records the scheduler source', function () {
    $event = scheduledEvent('heartbeats:beat');

    expect($event)->toBeInstanceOf(CallbackEvent::class)
        ->and($event->expression)->toBe('* * * * *');

    $event->run(app());

    expect(app(Heartbeats::class)->lastBeat(HeartbeatSource::Scheduler))->not->toBeNull();
});

test('the heartbeat check runs inside the schedule process without overlapping for 5 minutes', function () {
    $event = scheduledEvent('heartbeats:check');

    expect($event)->toBeInstanceOf(CallbackEvent::class)
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->expiresAt)->toBe(5);
});

test('the poll job counts only the active servers that were polled', function () {
    Server::factory()->count(2)->create(['is_active' => true]);
    Server::factory()->create(['is_active' => false]);

    $pollServer = Mockery::mock(PollServer::class);
    $pollServer->shouldReceive('handle')->twice()->andReturn(true, false);

    expect((new PollServers)->handle($pollServer))->toBe(1);
});
