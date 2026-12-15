<?php

declare(strict_types=1);

use App\Actions\Heartbeats\CheckHeartbeats;
use App\Enums\HeartbeatSource;
use App\Jobs\EnsureWeeksJob;
use App\Jobs\IngestServerLogsJob;
use App\Jobs\PollServers;
use App\Jobs\ReconcileServers;
use App\Jobs\RecordQueueHeartbeat;
use App\Support\Heartbeats;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('model:prune')->daily();
Schedule::job(new EnsureWeeksJob)->everyMinute();
Schedule::job(new PollServers)->everyTenSeconds();
Schedule::job(new ReconcileServers)->everyMinute();
Schedule::job(new IngestServerLogsJob)->everyThirtySeconds();
Schedule::command('social:prepare')->everyFiveMinutes()->timezone(config('mvp.timezone'))->withoutOverlapping(10);
Schedule::command('donations:ensure-period')->monthlyOn(1, '00:00')->timezone(config('mvp.timezone'))->withoutOverlapping();
Schedule::command('catalog:sync')->daily()->timezone(config('mvp.timezone'))->withoutOverlapping();
Schedule::command('catalog:check-freshness')->hourly()->withoutOverlapping();
Schedule::command('seo:indexnow')->hourly()->withoutOverlapping();
Schedule::call(fn (Heartbeats $heartbeats) => $heartbeats->beat(HeartbeatSource::Scheduler))->name('heartbeats:beat')->everyMinute();
Schedule::job(new RecordQueueHeartbeat)->everyMinute();
Schedule::call(fn (CheckHeartbeats $check) => $check->handle())->name('heartbeats:check')->everyMinute()->withoutOverlapping(5);
