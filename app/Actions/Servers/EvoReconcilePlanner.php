<?php

declare(strict_types=1);

namespace App\Actions\Servers;

use App\Integration\Server\Data\ConfigPlan;
use App\Models\ConfigApplication;
use App\Models\Server;
use App\Models\ServerOverride;
use App\Models\Week;
use App\Support\ScheduleWindow;

class EvoReconcilePlanner implements ReconcilePlanner
{
    public function __construct(
        private readonly BuildConfigPlan $buildPlan,
        private readonly ApplyServerConfig $applyConfig,
    ) {}

    public function forWindow(Server $server, ?Week $week, ScheduleWindow $window): ?ReconcilePlan
    {
        $plan = $this->buildPlan->handle($server, $week, $window);

        return $plan === null ? null : $this->planned($server, $plan);
    }

    public function forOverride(Server $server, ServerOverride $override): ReconcilePlan
    {
        return $this->planned($server, $override->configPlan());
    }

    private function planned(Server $server, ConfigPlan $plan): ReconcilePlan
    {
        return new ReconcilePlan(
            fn (): array => $this->applyConfig->snapshotFor($server, $plan),
            fn (?Week $week, string $blockKey): ConfigApplication => $this->applyConfig->handle($server, $plan, $week, $blockKey, $plan->mode),
        );
    }
}
