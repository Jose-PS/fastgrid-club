<?php

declare(strict_types=1);

namespace App\Actions\Servers;

use App\Models\ConfigApplication;
use App\Models\Week;
use Closure;

/** A game's desired config as reconcile sees it: its snapshot and how to apply it. */
final readonly class ReconcilePlan
{
    /**
     * @param  Closure(): array<string, mixed>  $snapshot
     * @param  Closure(?Week, string): ConfigApplication  $apply
     */
    public function __construct(
        private Closure $snapshot,
        private Closure $apply,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return ($this->snapshot)();
    }

    public function apply(?Week $week, string $blockKey): ConfigApplication
    {
        return ($this->apply)($week, $blockKey);
    }
}
