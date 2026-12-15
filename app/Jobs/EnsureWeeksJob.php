<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Weeks\EnsureWeeks;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class EnsureWeeksJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 240;

    public int $uniqueFor = 300;

    public function handle(EnsureWeeks $ensureWeeks): int
    {
        return $ensureWeeks->handle();
    }
}
