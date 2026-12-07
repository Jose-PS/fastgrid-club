<?php

declare(strict_types=1);

namespace App\Actions\Servers;

use App\Integration\Server\Data\AccConfig;
use App\Models\ConfigApplication;
use App\Models\Server;
use App\Models\ServerOverride;
use App\Models\Week;
use App\Support\ScheduleWindow;

class AccReconcilePlanner implements ReconcilePlanner
{
    public function __construct(
        private readonly BuildAccConfigPlan $buildPlan,
        private readonly ApplyAccConfig $applyConfig,
    ) {}

    public function forWindow(Server $server, ?Week $week, ScheduleWindow $window): ?ReconcilePlan
    {
        $config = $this->buildPlan->handle($server, $week, $window);

        return $config === null ? null : $this->planned($server, $config, true, false);
    }

    /** The override never stores the entry password, so reapplying it keeps the agent's current one. */
    public function forOverride(Server $server, ServerOverride $override): ReconcilePlan
    {
        return $this->planned($server, AccConfig::fromForm($override->plan), false, true);
    }

    private function planned(Server $server, AccConfig $config, bool $enforceNamePrefix, bool $keepPassword): ReconcilePlan
    {
        return new ReconcilePlan(
            fn (): array => $this->applyConfig->snapshotFor($config),
            fn (?Week $week, string $blockKey): ConfigApplication => $this->applyConfig->handle($server, $config, $week, $blockKey, $enforceNamePrefix, $keepPassword),
        );
    }
}
