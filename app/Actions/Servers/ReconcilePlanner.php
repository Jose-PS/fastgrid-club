<?php

declare(strict_types=1);

namespace App\Actions\Servers;

use App\Models\Server;
use App\Models\ServerOverride;
use App\Models\Week;
use App\Support\ScheduleWindow;

interface ReconcilePlanner
{
    public function forWindow(Server $server, ?Week $week, ScheduleWindow $window): ?ReconcilePlan;

    public function forOverride(Server $server, ServerOverride $override): ReconcilePlan;
}
