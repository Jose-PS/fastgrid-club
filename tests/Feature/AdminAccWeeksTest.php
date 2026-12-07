<?php

declare(strict_types=1);

use App\Enums\AccCarClass;
use App\Enums\ConfigSource;
use App\Models\AuditLog;
use App\Models\Car;
use App\Models\Proposal;
use App\Models\Server;
use App\Models\ServerDefaultConfig;
use App\Models\Track;
use App\Models\User;
use App\Models\Week;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Cache::flush();
    $this->travelTo(CarbonImmutable::parse('2026-11-11 12:00:00', 'Europe/Madrid'));
    $this->evo = Server::factory()->create(['is_active' => true]);
    $this->acc = Server::factory()->acc()->create(['is_active' => true, 'max_players' => 30]);
    $this->admin = User::factory()->admin()->create();
    $this->accTrack = Track::factory()->acc()->create(['max_pit_slot' => 40]);
    $this->accWeek = Week::factory()->for($this->acc)->startingAt(CarbonImmutable::parse('2026-11-16 00:00:00', 'Europe/Madrid'))->create();
});

function accAdminPayload(array $overrides = []): array
{
    return ['track_id' => test()->accTrack->id, 'category' => 'GT4', 'custom_title' => 'GT4 night', ...$overrides];
}

test('the acc default config saves circuit, category and title and is audited', function () {
    $this->actingAs($this->admin)
        ->put(route('admin.default-config.acc.update', $this->acc), accAdminPayload())
        ->assertSessionHasNoErrors();

    $config = ServerDefaultConfig::query()->where('server_id', $this->acc->id)->sole();

    expect($config->track_id)->toBe($this->accTrack->id)
        ->and($config->category)->toBe(AccCarClass::Gt4)
        ->and($config->custom_title)->toBe('GT4 night')
        ->and(AuditLog::query()->where('action', 'default_config.saved')->sole()->after)
        ->toBe(['track_id' => $this->accTrack->id, 'car_ids' => [], 'custom_title' => 'GT4 night', 'category' => 'GT4']);

    $this->get(route('admin.default-config.show', ['server' => $this->acc->slug]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('server.game', 'acc')
            ->where('config.category', 'GT4')
            ->has('accOptions.tracks', 1));
});

test('the acc default config rejects evo circuits and is not reachable for an evo server', function () {
    $evoTrack = Track::factory()->withPracticePair()->create();

    $this->actingAs($this->admin)
        ->put(route('admin.default-config.acc.update', $this->acc), accAdminPayload(['track_id' => $evoTrack->id]))
        ->assertSessionHasErrors('track_id');
    $this->put(route('admin.default-config.acc.update', $this->evo), accAdminPayload())->assertNotFound();

    expect(ServerDefaultConfig::query()->count())->toBe(0);
});

test('deleting from the acc tab removes only the acc default config', function () {
    ServerDefaultConfig::factory()->create(['server_id' => $this->evo->id]);
    ServerDefaultConfig::factory()->create(['server_id' => $this->acc->id, 'track_id' => $this->accTrack->id, 'category' => AccCarClass::Gt3]);

    $this->actingAs($this->admin)
        ->delete(route('admin.default-config.destroy', ['server' => $this->acc->slug]))
        ->assertSessionHasNoErrors();

    expect(ServerDefaultConfig::query()->pluck('server_id')->all())->toBe([$this->evo->id]);
});

test('forcing an acc week sets circuit and category', function () {
    $this->actingAs($this->admin)
        ->put(route('admin.weeks.acc.update', $this->accWeek), accAdminPayload())
        ->assertSessionHasNoErrors();

    $week = $this->accWeek->fresh();

    expect($week->track_id)->toBe($this->accTrack->id)
        ->and($week->category)->toBe(AccCarClass::Gt4)
        ->and($week->custom_title)->toBe('GT4 night')
        ->and($week->config_source)->toBe(ConfigSource::Admin)
        ->and($week->max_players)->toBe(30)
        ->and(AuditLog::query()->where('action', 'week.forced')->sole()->after)->toMatchArray(['category' => 'GT4']);
});

test('each force route only accepts weeks of its game', function () {
    $evoWeek = Week::factory()->for($this->evo)->create();

    $this->actingAs($this->admin)
        ->put(route('admin.weeks.acc.update', $evoWeek), accAdminPayload())
        ->assertNotFound();
    $this->put(route('admin.weeks.update', $this->accWeek), ['track_id' => Track::factory()->withPracticePair()->create()->id, 'cars' => [Car::factory()->create()->id]])
        ->assertNotFound();

    expect($this->accWeek->fresh()->config_source)->toBeNull();
});

test('choosing the winner of an acc fallback week copies its category', function () {
    $this->accWeek->update(['status' => 'scheduled', 'config_source' => ConfigSource::Fallback, 'resolved_at' => now()]);
    $proposal = accProposalFor($this->accWeek, AccCarClass::Gtc);

    $this->actingAs($this->admin)
        ->post(route('admin.weeks.winner', $this->accWeek), ['proposal_id' => $proposal->id])
        ->assertSessionHasNoErrors();

    expect($this->accWeek->fresh()->category)->toBe(AccCarClass::Gtc)
        ->and($this->accWeek->fresh()->proposal_id)->toBe($proposal->id);
});

function accProposalFor(Week $week, AccCarClass $category): Proposal
{
    return Proposal::factory()->create([
        'week_id' => $week->id,
        'track_id' => test()->accTrack->id,
        'category' => $category,
        'signature' => Proposal::accSignatureFor(test()->accTrack->id, $category),
    ]);
}
