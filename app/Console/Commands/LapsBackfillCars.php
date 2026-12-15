<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Stats\RecordBestLaps;
use App\Enums\Game;
use App\Models\Car;
use App\Models\Lap;
use App\Models\Week;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

#[Signature('laps:backfill-cars {--apply : Write the changes instead of only listing them}')]
#[Description('Fill the car of EVO laps stored without one when their week allowed a single car model')]
class LapsBackfillCars extends Command
{
    public function handle(RecordBestLaps $recordBestLaps): int
    {
        $laps = Lap::query()
            ->whereNull('car_id')
            ->whereHas('server', fn ($query) => $query->where('game', Game::Evo))
            ->orderBy('id')
            ->get();

        $weeks = Week::query()
            ->whereIn('server_id', $laps->pluck('server_id')->unique())
            ->with(['cars', 'track'])
            ->get();

        $plan = [];
        $skipped = [];

        foreach ($laps as $lap) {
            $week = $weeks->first(fn (Week $week): bool => $week->server_id === $lap->server_id
                && $week->starts_at <= $lap->recorded_at
                && $lap->recorded_at < $week->ends_at);

            if ($week === null) {
                $skipped['no week'][] = $lap->id;

                continue;
            }

            $car = $this->singleModelCar($week->cars);

            if ($car === null) {
                $skipped[$week->id.': '.($week->cars->isEmpty() ? 'no cars' : 'several models')][] = $lap->id;

                continue;
            }

            $plan[$week->id]['car'] = $car;
            $plan[$week->id]['week'] = $week;
            $plan[$week->id]['laps'][] = $lap;
        }

        $this->report($plan, $skipped);

        if (! $this->option('apply')) {
            $this->warn('Simulation only: nothing written. Run with --apply to write it.');

            return self::SUCCESS;
        }

        $assigned = collect($plan)->flatMap(fn (array $entry): array => array_map(fn (Lap $lap): Lap => $lap->setAttribute('car_id', $entry['car']->id), $entry['laps']));

        DB::transaction(function () use ($assigned): void {
            foreach ($assigned as $lap) {
                $lap->save();
            }
        });

        $recordBestLaps->handle($assigned);

        $this->info("Laps updated: {$assigned->count()}.");

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, Car>  $cars
     */
    private function singleModelCar(Collection $cars): ?Car
    {
        if ($cars->isEmpty()) {
            return null;
        }

        $models = $cars->map(fn (Car $car): string => mb_strtolower(trim(explode(' - ', $car->display_name)[0]).'|'.$car->brand))->unique();

        return $models->count() === 1 ? $cars->sortBy('id')->first() : null;
    }

    /**
     * @param  array<int, array{car: Car, week: Week, laps: array<int, Lap>}>  $plan
     * @param  array<string, array<int, int>>  $skipped
     */
    private function report(array $plan, array $skipped): void
    {
        foreach ($plan as $weekId => $entry) {
            $this->line(sprintf(
                'Week %d (%s): %s -> %s (car %d): %d laps to assign',
                $weekId,
                $entry['week']->track?->display ?? '-',
                explode(' - ', $entry['car']->display_name)[0],
                $entry['car']->display_name,
                $entry['car']->id,
                count($entry['laps']),
            ));
        }

        foreach ($skipped as $reason => $ids) {
            $this->line(sprintf('Skipped (%s): %d laps', $reason, count($ids)));
        }

        if ($plan === [] && $skipped === []) {
            $this->line('No laps without a car.');
        }
    }
}
