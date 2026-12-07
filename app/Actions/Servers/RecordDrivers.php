<?php

declare(strict_types=1);

namespace App\Actions\Servers;

use App\Enums\IdentityProvider;
use App\Models\Driver;
use App\Models\UserIdentity;
use Carbon\CarbonImmutable;

class RecordDrivers
{
    /**
     * @param  array<string, array{name: string|null, first: CarbonImmutable, last: CarbonImmutable}>  $info
     * @return array<string, int>
     */
    public function handle(array $info): array
    {
        if ($info === []) {
            return [];
        }

        $existing = Driver::query()->whereIn('steam_id', array_map('strval', array_keys($info)))->get()->keyBy('steam_id');

        $missing = array_values(array_diff(array_map('strval', array_keys($info)), $existing->keys()->all()));

        $userIds = $missing === [] ? collect() : UserIdentity::query()
            ->where('provider', IdentityProvider::Steam)
            ->whereIn('provider_id', $missing)
            ->pluck('user_id', 'provider_id');

        $ids = [];

        foreach ($info as $steamId => $data) {
            $steamId = (string) $steamId;
            $driver = $existing->get($steamId);

            if ($driver === null) {
                $driver = Driver::query()->create([
                    'steam_id' => $steamId,
                    'last_name' => $data['name'],
                    'user_id' => $userIds->get($steamId),
                    'first_seen_at' => $data['first'],
                    'last_seen_at' => $data['last'],
                ]);
            } else {
                $changes = [];

                if ($data['first'] < $driver->first_seen_at) {
                    $changes['first_seen_at'] = $data['first'];
                }

                if ($data['last'] >= $driver->last_seen_at) {
                    $changes['last_seen_at'] = $data['last'];

                    if ($data['name'] !== null) {
                        $changes['last_name'] = $data['name'];
                    }
                }

                if ($changes !== []) {
                    $driver->forceFill($changes)->save();
                }
            }

            $ids[$steamId] = $driver->id;
        }

        return $ids;
    }
}
