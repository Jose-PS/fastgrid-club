<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Game;
use App\Enums\RaceDurationType;
use App\Enums\WeatherType;
use App\Models\ScheduleVersion;
use App\Models\Server;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Server>
 */
class ServerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slug' => fake()->unique()->slug(2),
            'name' => fake()->unique()->words(2, true),
            'game' => Game::Evo,
            'driver' => 'fake',
            'ingame_prefix' => 'FastGrid',
            'max_players' => 24,
        ];
    }

    public function acc(): static
    {
        return $this->state(fn (): array => ['game' => Game::Acc]);
    }

    /** EVO servers start with the schedule the original migration seeded; ACC starts without one. */
    public function configure(): static
    {
        return $this->afterCreating(function (Server $server): void {
            if ($server->game === Game::Evo) {
                $this->createDefaultSchedule($server);
            }
        });
    }

    private function createDefaultSchedule(Server $server): void
    {
        $version = ScheduleVersion::query()->create([
            'server_id' => $server->id,
            'effective_from' => '2025-12-31 23:00:00+00',
        ]);

        $base = ['start_hour' => 14, 'weather' => WeatherType::Clear];

        foreach (range(1, 7) as $weekday) {
            $version->segments()->create([...$base, 'weekday' => $weekday, 'starts_at' => '00:00', 'practice_minutes' => 120]);
        }

        $version->segments()->create([
            ...$base,
            'weekday' => 6,
            'starts_at' => '18:00',
            'qualifying_minutes' => 30,
            'race_duration_type' => RaceDurationType::Time,
            'race_minutes' => 20,
        ]);
    }
}
