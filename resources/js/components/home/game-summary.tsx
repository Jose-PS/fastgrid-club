import { Link, usePage } from '@inertiajs/react';
import { CircleHelp, PowerOff, Vote, Wifi } from 'lucide-react';
import { CarLabel } from '@/components/car-label';
import { DriverName } from '@/components/home/driver-name';
import type { WeekConfiguration } from '@/components/home/week-configuration';
import { TrackDiagram, TrackSvgFigure } from '@/components/track-diagram';
import type { TrackSvgData } from '@/components/track-diagram';
import { usePublicRoutes } from '@/hooks/use-public-routes';
import { useServerStatus } from '@/hooks/use-server-status';
import { useT } from '@/hooks/use-t';
import { formatDateTime, formatNumber } from '@/lib/datetime';
import { formatLapTime } from '@/lib/lap-time';
import type { ServerStatus } from '@/lib/server-status';
import { cn } from '@/lib/utils';
import type { GameKey } from '@/types/proposals';

export type TopLap = {
    position: number;
    driver: string;
    hidden: boolean;
    isYou: boolean;
    car: string;
    lapMs: number;
};

export type GameSummaryData = {
    game: GameKey;
    status: ServerStatus;
    trackSvg: TrackSvgData | null;
    week: {
        configuration: WeekConfiguration | null;
        nextRaceStart: string | null;
    };
    topLaps: TopLap[];
};

const VISIBLE_CARS = 3;

const linkClass =
    'inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-sm border px-3 text-sm font-semibold transition-colors duration-150 ease-out';

export function GameSummary({ summary }: { summary: GameSummaryData }) {
    const { game, week, topLaps } = summary;
    const t = useT();
    const { locale } = usePage<{ locale: string }>().props;
    const routes = usePublicRoutes();
    const { status } = useServerStatus(summary.status, game);
    const configuration = week.configuration;
    const lengthM = configuration?.lengthM ?? null;
    const hiddenCars = Math.max(
        0,
        (configuration?.cars.length ?? 0) - VISIBLE_CARS,
    );
    const Icon = {
        online: Wifi,
        offline: PowerOff,
        unavailable: CircleHelp,
    }[status.status];
    const stateLabel = {
        online: t('status.online'),
        offline: t('status.offline'),
        unavailable: t('status.unavailable'),
    }[status.status];

    return (
        <article
            aria-labelledby={`${game}-title`}
            className="grid min-w-0 grid-cols-1 content-start gap-5 rounded-lg border border-border bg-surface p-4.5 md:p-6 lg:row-span-5 lg:grid-rows-subgrid"
        >
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                <h2
                    id={`${game}-title`}
                    className="min-w-0 font-display text-[26px] leading-tight font-bold tracking-[-0.02em] text-balance break-words"
                >
                    {t(`game.${game}`)}
                </h2>
                <span
                    className={cn(
                        'inline-flex items-center gap-2 text-[15px] font-semibold',
                        status.status === 'online' && 'text-ok',
                        status.status === 'offline' && 'text-err',
                        status.status === 'unavailable' && 'text-warn',
                    )}
                >
                    <Icon className="size-4" aria-hidden="true" />
                    {stateLabel}
                </span>
                {status.status === 'online' && status.players !== null ? (
                    <span className="basis-full text-sm font-normal text-muted tabular-nums">
                        {status.players}{' '}
                        {status.maxPlayers === null
                            ? t('status.pilots')
                            : t('status.pilotsOf', {
                                  total: status.maxPlayers,
                              })}
                    </span>
                ) : null}
            </div>

            <div className="grid min-w-0 gap-3 rounded-md border border-border bg-bg p-3.5">
                <div className="flex items-center gap-4">
                    <div className="w-28 shrink-0">
                        {summary.trackSvg !== null ? (
                            <TrackSvgFigure
                                data={{
                                    ...summary.trackSvg,
                                    attribution: null,
                                }}
                                label={t('status.trackAria', {
                                    track: status.track ?? '',
                                })}
                            />
                        ) : (
                            <TrackDiagram />
                        )}
                    </div>
                    <div className="grid min-w-0 gap-1.5">
                        <p className="font-display text-xl leading-tight font-bold tracking-[-0.015em]">
                            {configuration?.track ?? t('cal.tba')}
                        </p>
                        <div className="flex flex-wrap items-center gap-1.5 text-sm">
                            {lengthM !== null ? (
                                <span className="rounded-sm border border-border px-2 py-0.5 mono text-[13px]">
                                    {formatNumber(lengthM / 1000, locale, {
                                        maximumFractionDigits: 1,
                                    })}{' '}
                                    km
                                </span>
                            ) : null}
                            {configuration?.category ? (
                                <span className="rounded-sm border border-border-strong px-2 py-0.5">
                                    {t(`props.group.${configuration.category}`)}
                                </span>
                            ) : (
                                configuration?.cars
                                    .slice(0, VISIBLE_CARS)
                                    .map((car) => (
                                        <CarLabel
                                            key={car}
                                            name={car}
                                            className="max-w-full rounded-sm border border-border-strong px-2 py-0.5 break-words"
                                        />
                                    ))
                            )}
                            {hiddenCars > 0 ? (
                                <span className="text-muted">
                                    {t('game.moreCars', { count: hiddenCars })}
                                </span>
                            ) : null}
                        </div>
                    </div>
                </div>
                {summary.trackSvg?.attribution ? (
                    <p className="text-xs text-muted">
                        {summary.trackSvg.attribution}
                    </p>
                ) : null}
            </div>

            <p className="text-sm">
                <span className="text-muted">{t('game.nextRace')}: </span>
                <span className="font-semibold">
                    {week.nextRaceStart === null
                        ? t('game.noRace')
                        : formatDateTime(new Date(week.nextRaceStart), locale, {
                              weekday: 'short',
                              day: 'numeric',
                              month: 'short',
                          })}
                </span>
            </p>

            <div className="grid min-w-0 grid-cols-1 gap-2">
                <h3 className="text-xs font-semibold tracking-[0.07em] text-muted uppercase">
                    {configuration?.category
                        ? t('game.topLapsCategory', {
                              category: t(
                                  `props.group.${configuration.category}`,
                              ),
                          })
                        : t('game.topLaps')}
                </h3>
                {topLaps.length > 0 ? (
                    <ol className="m-0 grid min-w-0 list-none grid-cols-1 gap-1.5 p-0">
                        {topLaps.map((lap) => (
                            <li
                                key={lap.position}
                                className="flex min-w-0 items-baseline gap-3 text-sm"
                            >
                                <span className="w-4 shrink-0 mono text-muted">
                                    {lap.position}
                                </span>
                                <span className="flex min-w-0 flex-1 items-baseline gap-2">
                                    <DriverName
                                        name={lap.driver}
                                        hidden={lap.hidden}
                                        isYou={lap.isYou}
                                    />
                                    <span className="min-w-0 truncate text-xs text-muted">
                                        {lap.car}
                                    </span>
                                </span>
                                <span className="shrink-0 mono font-semibold">
                                    {formatLapTime(lap.lapMs)}
                                </span>
                            </li>
                        ))}
                    </ol>
                ) : (
                    <p className="text-sm text-muted">{t('game.noLaps')}</p>
                )}
            </div>

            <div className="flex gap-2">
                <Link
                    href={routes.game(game).url}
                    className={cn(
                        linkClass,
                        'border-primary bg-primary text-on-primary hover:brightness-110',
                    )}
                >
                    {t('game.view')}
                </Link>
                <Link
                    href={routes.proposals(game).url}
                    className={cn(
                        linkClass,
                        'border-border-strong text-fg hover:bg-surface-2',
                    )}
                >
                    <Vote className="size-4" aria-hidden="true" />
                    {t('game.vote')}
                </Link>
            </div>
        </article>
    );
}
