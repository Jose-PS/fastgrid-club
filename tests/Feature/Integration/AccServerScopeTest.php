<?php

declare(strict_types=1);

use App\Actions\Catalog\SyncCatalog;
use App\Actions\Proposals\ProposalListing;
use App\Enums\Game;
use App\Integration\Server\ZinoMetadata;
use App\Models\CatalogSync;
use App\Models\Server;
use App\Models\Track;
use App\Models\Week;
use App\Support\PublicStatus;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/ZinoPanelHelpers.php';
require_once __DIR__.'/AccHelpers.php';

function activeAccServer(): Server
{
    $server = accServer();
    $server->update(['is_active' => true]);

    return $server;
}

test('catalog:sync creates the acc circuits with their dlc flag without touching the evo ones', function () {
    accFake();
    activeAccServer();
    $evo = Track::factory()->create();
    $gone = Track::factory()->acc()->create(['token' => 'old_track']);
    $monza = Track::factory()->acc()->create(['token' => 'monza', 'display' => 'Old name', 'proposable' => false]);

    $this->artisan('catalog:sync', ['server' => 'acc'])->assertSuccessful();

    $acc = Track::query()->ofGame(Game::Acc)->where('active', true)->orderBy('token')->get();

    expect($acc->pluck('token')->all())->toBe(['kyalami', 'monza'])
        ->and($acc->pluck('is_dlc')->all())->toBe([true, false])
        ->and($acc->pluck('mode')->unique()->all())->toBe([null])
        ->and($acc[0]->max_pit_slot)->toBe(40)
        ->and($monza->fresh()->display)->toBe('Monza')
        ->and($monza->fresh()->proposable)->toBeFalse()
        ->and($gone->fresh()->active)->toBeFalse()
        ->and($evo->fresh()->active)->toBeTrue()
        ->and(CatalogSync::query()->sole()->summary['tracks'])->toBe(['created' => 1, 'updated' => 1, 'deactivated' => 1]);

    $this->artisan('catalog:check-freshness')->expectsOutput('acc: fresh')->assertSuccessful();
});

test('the evo catalog sync leaves the acc circuits alone', function () {
    $acc = Track::factory()->acc()->create(['token' => 'monza']);

    app(SyncCatalog::class)->handle(Server::factory()->create(), ZinoMetadata::toCatalog(zinoFixture('metadata')));

    expect($acc->fresh()->active)->toBeTrue()
        ->and($acc->fresh()->game)->toBe(Game::Acc);
});

test('the evo proposal lists never offer acc circuits', function () {
    $evo = Track::factory()->withPracticePair()->create();
    Track::factory()->acc()->create(['token' => 'monza']);

    expect(array_column(app(ProposalListing::class)->options()['tracks'], 'id'))->toBe([$evo->id])
        ->and(Track::query()->proposable()->pluck('id')->all())->toBe([$evo->id]);
});

test('reconcile skips the acc server while weeks and poll reach it', function () {
    accFake();
    activeAccServer();
    $evo = Server::factory()->create(['is_active' => true]);

    $this->artisan('servers:reconcile')->doesntExpectOutputToContain('acc:')->assertSuccessful();
    $this->artisan('weeks:ensure')->assertSuccessful();

    Http::assertNothingSent();
    expect(Week::query()->where('server_id', accServer()->id)->exists())->toBeTrue()
        ->and(Week::query()->where('server_id', $evo->id)->exists())->toBeTrue();

    $this->artisan('servers:poll')->expectsOutput('Servers polled: 2.')->assertSuccessful();

    Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/api/server/status'));
});

test('the public status keeps using the evo server when acc is active too', function () {
    activeAccServer();
    $evo = Server::factory()->create(['is_active' => true]);

    expect(app(PublicStatus::class)->activeServer()?->id)->toBe($evo->id);
});
