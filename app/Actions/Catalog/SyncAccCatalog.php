<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Actions\Alerts\CloseAlert;
use App\Actions\Audit\RecordAudit;
use App\Actions\Proposals\ProposalListing;
use App\Enums\AlertType;
use App\Enums\Game;
use App\Integration\Server\Data\AccCatalog;
use App\Models\Car;
use App\Models\CatalogSync;
use App\Models\Server;
use App\Models\Track;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SyncAccCatalog
{
    public function __construct(
        private readonly RecordAudit $recordAudit,
        private readonly CloseAlert $closeAlert,
        private readonly ProposalListing $listing,
    ) {}

    /**
     * @return array<string, array{svg_slug: string, length_m: int}>
     */
    public static function trackAssets(): array
    {
        return json_decode((string) file_get_contents(database_path('data/acc-tracks.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    public function handle(Server $server, AccCatalog $catalog, ?User $actor = null): CatalogSync
    {
        $startedAt = now();

        $sync = DB::transaction(function () use ($server, $catalog, $startedAt, $actor): CatalogSync {
            $sync = CatalogSync::query()->create([
                'server_id' => $server->id,
                'summary' => [
                    'cars' => $this->syncCars($catalog),
                    'tracks' => $this->syncTracks($catalog),
                    'unpaired_race_tracks' => [],
                ],
                'started_at' => $startedAt,
                'finished_at' => now(),
            ]);

            $this->recordAudit->handle($actor, 'catalog.synced', $sync, null, $sync->summary);

            return $sync;
        });

        $this->closeAlert->forSubject(AlertType::CatalogStale, $server);
        $this->listing->forgetCatalog();

        return $sync;
    }

    /**
     * @return array{created: int, updated: int, deactivated: int}
     */
    private function syncCars(AccCatalog $catalog): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'deactivated' => 0];
        $existing = Car::query()->ofGame(Game::Acc)->get()->keyBy('internal_name');
        $seenIds = [];
        $syncedAt = now();

        foreach ($catalog->cars as $catalogCar) {
            $ref = (string) $catalogCar->id;
            $car = $existing->get($ref);
            $isNew = $car === null;

            $car ??= new Car([
                'game' => Game::Acc,
                'internal_name' => $ref,
                'classes' => [],
                'proposable' => false,
            ]);

            $car->fill([
                'display_name' => $catalogCar->name,
                'brand' => Car::brandFromDisplayName($catalogCar->name),
                'category' => $catalogCar->carGroup,
                'is_dlc' => $catalogCar->isDlc,
                'active' => true,
            ]);

            if ($isNew) {
                $counts['created']++;
            } elseif ($car->isDirty()) {
                $counts['updated']++;
            }

            $car->synced_at = $syncedAt;
            $car->save();

            $existing->put($ref, $car);
            $seenIds[] = $car->id;
        }

        $counts['deactivated'] = Car::query()
            ->ofGame(Game::Acc)
            ->where('active', true)
            ->whereNotIn('id', $seenIds)
            ->update(['active' => false]);

        return $counts;
    }

    /**
     * @return array{created: int, updated: int, deactivated: int}
     */
    private function syncTracks(AccCatalog $catalog): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'deactivated' => 0];
        $existing = Track::query()->ofGame(Game::Acc)->get()->keyBy('token');
        $assets = self::trackAssets();
        $seenIds = [];
        $syncedAt = now();

        foreach ($catalog->tracks as $catalogTrack) {
            $track = $existing->get($catalogTrack->id);
            $isNew = $track === null;

            $track ??= new Track([
                'game' => Game::Acc,
                'mode' => null,
                'token' => $catalogTrack->id,
                'proposable' => true,
            ]);

            $track->fill([
                'display' => $catalogTrack->name,
                'track' => $catalogTrack->id,
                'layout' => '',
                'event_name' => '',
                'max_pit_slot' => $catalogTrack->maxSlots,
                'is_dlc' => $catalogTrack->isDlc,
                'active' => true,
            ]);

            if (isset($assets[$catalogTrack->id])) {
                $track->fill($assets[$catalogTrack->id]);
            }

            if ($isNew) {
                $counts['created']++;
            } elseif ($track->isDirty()) {
                $counts['updated']++;
            }

            $track->synced_at = $syncedAt;
            $track->save();

            $existing->put($catalogTrack->id, $track);
            $seenIds[] = $track->id;
        }

        $counts['deactivated'] = Track::query()
            ->ofGame(Game::Acc)
            ->where('active', true)
            ->whereNotIn('id', $seenIds)
            ->update(['active' => false]);

        return $counts;
    }
}
