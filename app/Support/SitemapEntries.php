<?php

declare(strict_types=1);

namespace App\Support;

use App\Actions\Donations\DonationPayload;
use App\Actions\Proposals\TargetWeek;
use App\Enums\Game;
use App\Models\BestLap;
use App\Models\DonationMethod;
use App\Models\DonationPeriod;
use App\Models\Proposal;
use App\Models\RaceResult;
use App\Models\ScheduleVersion;
use App\Models\Server;
use App\Models\Vote;
use App\Models\Week;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class SitemapEntries
{
    public function __construct(
        private readonly PageMeta $pageMeta,
        private readonly DonationPayload $donationPayload,
        private readonly TargetWeek $targetWeek,
    ) {}

    /**
     * @return array<int, array{loc: string, alternates: array<string, string>, lastmod: CarbonImmutable|null}>
     */
    public function all(): array
    {
        $pages = array_map(fn (string $name): array => [$name, null], PageMeta::sitemapRoutes());

        foreach (Server::query()->where('is_active', true)->orderBy('id')->get()->unique(fn (Server $server): string => $server->game->value) as $server) {
            foreach (PageMeta::sitemapGameRoutes() as $name) {
                $pages[] = [$name, $server];
            }
        }

        if ($this->donationPayload->get()['visible']) {
            $pages[] = ['donate', null];
        }

        $entries = [];

        foreach ($pages as [$name, $server]) {
            $alternates = $this->pageMeta->alternates($name, $server === null ? [] : ['game' => $server->game]);
            $lastmod = $this->lastmod($name, $server);

            foreach (['en', 'es'] as $locale) {
                $entries[] = ['loc' => $alternates[$locale], 'alternates' => $alternates, 'lastmod' => $lastmod];
            }
        }

        return $entries;
    }

    public function lastmod(string $name, ?Server $server = null): ?CarbonImmutable
    {
        return match ($name) {
            'home' => $this->latest([
                $this->activeWeeks()->max('updated_at'),
                DonationPeriod::query()->max('updated_at'),
                DonationMethod::query()->max('updated_at'),
                BestLap::query()->max('achieved_at'),
                RaceResult::query()
                    ->whereHas('session', fn (Builder $query) => $query->whereIn('server_id', Server::query()->ofGame(Game::Evo)->select('id')))
                    ->max('created_at'),
            ]),
            'game' => $server === null ? null : $this->latest([
                $server->weeks()->max('updated_at'),
                ScheduleVersion::query()->where('server_id', $server->id)->max('updated_at'),
                BestLap::query()->join('tracks', 'tracks.id', '=', 'best_laps.track_id')->where('tracks.game', $server->game)->max('best_laps.achieved_at'),
                RaceResult::query()
                    ->whereHas('session', fn (Builder $query) => $query->whereIn('server_id', Server::query()->ofGame($server->game)->select('id')))
                    ->max('created_at'),
            ]),
            'calendar' => $server === null ? null : $this->latest([
                $server->weeks()->max('updated_at'),
                ScheduleVersion::query()->where('server_id', $server->id)->max('updated_at'),
            ]),
            'proposals' => $server === null ? null : $this->proposalsLastmod($server),
            'donate' => $this->latest([
                DonationPeriod::query()->max('updated_at'),
                DonationMethod::query()->max('updated_at'),
            ]),
            default => null,
        };
    }

    private function proposalsLastmod(Server $server): ?CarbonImmutable
    {
        $week = $this->targetWeek->find($server);

        if ($week === null) {
            return null;
        }

        return $this->latest([
            $week->updated_at?->toDateTimeString(),
            Proposal::query()->where('week_id', $week->id)->max('updated_at'),
            Vote::query()->where('week_id', $week->id)->max('updated_at'),
        ]);
    }

    /**
     * @return Builder<Week>
     */
    private function activeWeeks(): Builder
    {
        return Week::query()->whereHas('server', fn (Builder $query) => $query->where('is_active', true));
    }

    /**
     * @param  array<int, mixed>  $values
     */
    private function latest(array $values): ?CarbonImmutable
    {
        $dates = array_map(
            fn (mixed $value): CarbonImmutable => CarbonImmutable::parse((string) $value),
            array_filter($values, fn (mixed $value): bool => $value !== null && $value !== ''),
        );

        if ($dates === []) {
            return null;
        }

        return collect($dates)->max();
    }
}
