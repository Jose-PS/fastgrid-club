<?php

declare(strict_types=1);

use App\Actions\Proposals\CastVote;
use App\Actions\Proposals\CreateProposal;
use App\Actions\Proposals\TargetWeek;
use App\Actions\Weeks\ResolveWeek;
use App\Enums\AccCarClass;
use App\Enums\AlertType;
use App\Enums\ConfigSource;
use App\Enums\VoteResult;
use App\Enums\WeekStatus;
use App\Http\Requests\StoreAccProposalRequest;
use App\Mail\WeekWithoutWinnerMail;
use App\Models\Alert;
use App\Models\Car;
use App\Models\Proposal;
use App\Models\Server;
use App\Models\ServerDefaultConfig;
use App\Models\Track;
use App\Models\User;
use App\Models\Vote;
use App\Models\Week;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Cache::flush();
    Mail::fake();
    $this->withHeader('Accept-Language', 'es');
    $this->travelTo(CarbonImmutable::parse('2026-11-11 12:00:00', 'Europe/Madrid'));

    $starts = CarbonImmutable::parse('2026-11-16 00:00:00', 'Europe/Madrid');
    $this->evo = Server::factory()->create(['is_active' => true]);
    $this->acc = Server::factory()->acc()->create(['is_active' => true, 'max_players' => 30]);
    $this->evoWeek = Week::factory()->for($this->evo)->startingAt($starts)->create();
    $this->accWeek = Week::factory()->for($this->acc)->startingAt($starts)->create();
    $this->accTrack = Track::factory()->acc()->create(['max_pit_slot' => 40]);
    $this->user = User::factory()->withSteam()->create();
});

function accProposal(Week $week, int $votes, AccCarClass $category = AccCarClass::Gt3, array $attributes = []): Proposal
{
    $trackId = $attributes['track_id'] ?? test()->accTrack->id;
    $proposal = Proposal::factory()->create([
        'week_id' => $week->id,
        'track_id' => $trackId,
        'category' => $category,
        'signature' => Proposal::accSignatureFor($trackId, $category),
        ...$attributes,
    ]);
    Vote::factory()->count($votes)->create(['proposal_id' => $proposal->id]);

    return $proposal;
}

function accProposalErrors(array $data): array
{
    $request = new StoreAccProposalRequest;

    return Validator::make($data, $request->rules(), $request->messages())->errors()->toArray();
}

function resolveAccWeek(): void
{
    test()->travelTo(CarbonImmutable::parse('2026-11-16 00:00:00', 'Europe/Madrid'));
    app(ResolveWeek::class)->handle(test()->accWeek->id);
}

test('the acc proposal request accepts any active acc circuit, dlc included, and a known category', function () {
    $dlc = Track::factory()->acc()->create(['is_dlc' => true, 'proposable' => false]);

    expect(accProposalErrors(['track_id' => $dlc->id, 'category' => 'GT4']))->toBe([]);
});

test('the acc proposal request rejects evo or inactive circuits and unknown categories', function (Closure $track, string $category, string $field) {
    expect(accProposalErrors(['track_id' => $track()->id, 'category' => $category]))->toHaveKey($field);
})->with([
    'evo circuit' => [fn () => Track::factory()->withPracticePair()->create(), 'GT3', 'track_id'],
    'inactive acc circuit' => [fn () => Track::factory()->acc()->inactive()->create(), 'GT3', 'track_id'],
    'unknown category' => [fn () => test()->accTrack, 'GT1', 'category'],
]);

test('an acc proposal stores the circuit and category without cars on the acc week', function () {
    $proposal = app(CreateProposal::class)->handle($this->user, $this->acc, $this->accTrack->id, [], AccCarClass::Gt3);

    expect($proposal->week_id)->toBe($this->accWeek->id)
        ->and($proposal->category)->toBe(AccCarClass::Gt3)
        ->and($proposal->signature)->toBe(sha1($this->accTrack->id.':GT3'))
        ->and($proposal->cars()->count())->toBe(0);
});

test('the same circuit and category cannot be proposed twice in the acc week but another category can', function () {
    accProposal($this->accWeek, 0, AccCarClass::Gt3);

    expect(fn () => app(CreateProposal::class)->handle($this->user, $this->acc, $this->accTrack->id, [], AccCarClass::Gt3))
        ->toThrow(ValidationException::class, __('props.duplicate'));

    $other = app(CreateProposal::class)->handle($this->user, $this->acc, $this->accTrack->id, [], AccCarClass::Gt4);

    expect($other->category)->toBe(AccCarClass::Gt4);
});

test('the proposal limit counts per server week, so a user can propose in evo and acc', function () {
    $evoTrack = Track::factory()->withPracticePair()->create();
    $create = app(CreateProposal::class);

    $create->handle($this->user, $this->acc, $this->accTrack->id, [], AccCarClass::Gt3);
    $create->handle($this->user, $this->evo, $evoTrack->id, [Car::factory()->create()->id]);

    expect(fn () => $create->handle($this->user, $this->acc, $this->accTrack->id, [], AccCarClass::Gt4))
        ->toThrow(ValidationException::class, __('props.quota'))
        ->and(Proposal::query()->where('week_id', $this->evoWeek->id)->count())->toBe(1)
        ->and(Proposal::query()->where('week_id', $this->accWeek->id)->count())->toBe(1);
});

test('a user votes in the evo and the acc week of the same calendar week', function () {
    $evoProposal = Proposal::factory()->create(['week_id' => $this->evoWeek->id, 'user_id' => $this->user->id]);
    $accProposal = accProposal($this->accWeek, 0);
    $castVote = app(CastVote::class);

    expect($castVote->handle($this->user, $evoProposal))->toBe(VoteResult::Voted)
        ->and($castVote->handle($this->user, $accProposal))->toBe(VoteResult::Voted)
        ->and(Vote::query()->where('user_id', $this->user->id)->count())->toBe(2);
});

test('the target week belongs to the server asked for', function () {
    $target = app(TargetWeek::class);

    expect($target->find($this->acc)?->id)->toBe($this->accWeek->id)
        ->and($target->find($this->evo)?->id)->toBe($this->evoWeek->id);
});

test('weeks:ensure creates the current and next acc weeks', function () {
    $this->artisan('weeks:ensure')->assertSuccessful();

    $statuses = Week::query()->where('server_id', $this->acc->id)->orderBy('starts_at')->pluck('status')->all();

    expect($statuses)->toBe([WeekStatus::Active, WeekStatus::Voting]);
});

test('the acc proposal with most votes sets the circuit and category of the week', function () {
    accProposal($this->accWeek, 1, AccCarClass::Gt4);
    $winner = accProposal($this->accWeek, 2, AccCarClass::Gt3);

    resolveAccWeek();
    $week = $this->accWeek->fresh();

    expect($week->proposal_id)->toBe($winner->id)
        ->and($week->track_id)->toBe($this->accTrack->id)
        ->and($week->category)->toBe(AccCarClass::Gt3)
        ->and($week->config_source)->toBe(ConfigSource::Proposal)
        ->and($week->max_players)->toBe(30)
        ->and($week->cars()->count())->toBe(0);
});

test('an acc tie goes to the oldest proposal', function () {
    $older = accProposal($this->accWeek, 2, AccCarClass::Gt2, ['created_at' => now()->subHour()]);
    accProposal($this->accWeek, 2, AccCarClass::Gt3);

    resolveAccWeek();

    expect($this->accWeek->fresh()->category)->toBe(AccCarClass::Gt2)
        ->and($this->accWeek->fresh()->proposal_id)->toBe($older->id);
});

test('an acc week without votes takes the acc default config and warns the admins', function () {
    User::factory()->admin()->create();
    ServerDefaultConfig::factory()->create([
        'server_id' => $this->acc->id,
        'track_id' => $this->accTrack->id,
        'category' => AccCarClass::Tcx,
        'custom_title' => 'Touring night',
    ]);
    accProposal($this->accWeek, 0);

    resolveAccWeek();
    $week = $this->accWeek->fresh();

    expect($week->track_id)->toBe($this->accTrack->id)
        ->and($week->category)->toBe(AccCarClass::Tcx)
        ->and($week->custom_title)->toBe('Touring night')
        ->and($week->config_source)->toBe(ConfigSource::Fallback)
        ->and(Alert::query()->where('type', AlertType::WeekFallbackPendingReview)->where('server_id', $this->acc->id)->exists())->toBeTrue();
    Mail::assertQueued(WeekWithoutWinnerMail::class, 1);
});

test('an acc week without votes nor default config stays without circuit', function () {
    resolveAccWeek();
    $week = $this->accWeek->fresh();

    expect($week->track_id)->toBeNull()
        ->and($week->category)->toBeNull()
        ->and($week->config_source)->toBe(ConfigSource::Fallback);
});

test('a user proposes a circuit and category in acc through the game routes', function () {
    $this->actingAs($this->user)
        ->post(route('proposals.store', ['game' => 'acc']), ['track_id' => $this->accTrack->id, 'category' => 'GT3'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('es.proposals', ['game' => 'acc']));

    $proposal = Proposal::query()->sole();

    expect($proposal->week_id)->toBe($this->accWeek->id)
        ->and($proposal->category)->toBe(AccCarClass::Gt3)
        ->and($proposal->signature)->toBe(Proposal::accSignatureFor($this->accTrack->id, AccCarClass::Gt3));
});

test('an acc proposal without a valid circuit or category is rejected', function (array $payload, string $field) {
    $this->actingAs($this->user)
        ->post(route('proposals.store', ['game' => 'acc']), $payload)
        ->assertSessionHasErrors($field);

    expect(Proposal::query()->count())->toBe(0);
})->with([
    'unknown circuit' => [['track_id' => 999999, 'category' => 'GT3'], 'track_id'],
    'missing category' => [['track_id' => 1], 'category'],
]);

test('a user votes an acc proposal through the game routes', function () {
    $proposal = accProposal($this->accWeek, 0);

    $this->actingAs($this->user)
        ->post(route('proposals.vote', ['game' => 'acc', 'proposal' => $proposal]))
        ->assertSessionHasNoErrors();

    expect(Vote::query()->sole()->proposal_id)->toBe($proposal->id);
});

test('an evo proposal is not found through the acc routes', function () {
    $evoProposal = Proposal::factory()->create(['week_id' => $this->evoWeek->id, 'user_id' => $this->user->id]);

    $this->actingAs($this->user)->post(route('proposals.vote', ['game' => 'acc', 'proposal' => $evoProposal]))->assertNotFound();
    $this->actingAs($this->user)->delete(route('proposals.destroy', ['game' => 'acc', 'proposal' => $evoProposal]))->assertNotFound();

    expect(Vote::query()->count())->toBe(0);
});

test('the status endpoint of acc answers with the evo format plus the live drivers', function () {
    $evo = $this->getJson('/api/estado')->assertOk()->json();
    $acc = $this->getJson('/api/estado/acc')->assertOk()->json();

    expect(array_keys($evo))->not->toContain('drivers')
        ->and(array_keys($acc))->toBe([...array_keys($evo), 'drivers']);
});
