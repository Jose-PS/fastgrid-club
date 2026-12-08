import { router, usePage } from '@inertiajs/react';
import { EmptyPanel } from '@/components/home/home-section';
import { DriverName } from '@/components/home/driver-name';
import { StatsPagination } from '@/components/home/stats-pagination';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useT } from '@/hooks/use-t';
import { formatDate } from '@/lib/datetime';
import { ALL_OPTION, homeStatsUrl } from '@/lib/home-stats';
import type { BestLaps as BestLapsData } from '@/lib/home-stats';
import { formatGap, formatLapTime } from '@/lib/lap-time';
import { cn } from '@/lib/utils';

const headClass =
    'px-3.5 text-xs font-semibold tracking-[0.06em] text-muted uppercase';
const cellClass = 'px-3.5 py-3';

export function BestLaps({
    data,
    titleId,
    locale,
    queryPrefix = 'lb',
    only = 'bestLaps',
}: {
    data: BestLapsData;
    titleId: string;
    locale: string;
    queryPrefix?: string;
    only?: string;
}) {
    const t = useT();
    const { url } = usePage();
    const { options, selected, rows, pagination } = data;
    const showTrack = selected.trackId === null;
    const showGap = rows.some((row) => row.gapMs !== null);
    const { categories } = options;
    const current = {
        [`${queryPrefix}_car`]: selected.carId ?? null,
        [`${queryPrefix}_category`]: selected.category ?? null,
    };

    const visit = (changes: Record<string, number | string | null>) => {
        router.get(
            homeStatsUrl(url, { [`${queryPrefix}_page`]: null, ...changes }),
            {},
            {
                only: [only],
                preserveScroll: true,
                preserveState: true,
                replace: true,
            },
        );
    };

    const toValue = (value: string): number | null =>
        value === ALL_OPTION ? null : Number(value);

    return (
        <div className="grid gap-4">
            <div className="flex flex-wrap items-end gap-4">
                <div className="grid gap-1.5">
                    <label
                        htmlFor={`${queryPrefix}-track`}
                        className="text-[13px] font-semibold text-muted"
                    >
                        {t('lb.circuit')}
                    </label>
                    <Select
                        value={String(selected.trackId ?? ALL_OPTION)}
                        onValueChange={(value) =>
                            visit({
                                ...current,
                                [`${queryPrefix}_track`]: toValue(value),
                            })
                        }
                    >
                        <SelectTrigger
                            id={`${queryPrefix}-track`}
                            className="min-w-56"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_OPTION}>
                                {t('lb.all')}
                            </SelectItem>
                            {options.tracks.map((track) => (
                                <SelectItem
                                    key={track.id}
                                    value={String(track.id)}
                                >
                                    {track.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                {categories === undefined ? (
                    <div className="grid gap-1.5">
                        <label
                            htmlFor={`${queryPrefix}-car`}
                            className="text-[13px] font-semibold text-muted"
                        >
                            {t('lb.car')}
                        </label>
                        <Select
                            value={String(selected.carId ?? ALL_OPTION)}
                            onValueChange={(value) =>
                                visit({
                                    ...current,
                                    [`${queryPrefix}_car`]: toValue(value),
                                })
                            }
                        >
                            <SelectTrigger
                                id={`${queryPrefix}-car`}
                                className="min-w-56"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL_OPTION}>
                                    {t('lb.all')}
                                </SelectItem>
                                {(options.cars ?? []).map((car) => (
                                    <SelectItem
                                        key={car.id}
                                        value={String(car.id)}
                                    >
                                        {car.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                ) : (
                    <div className="grid gap-1.5">
                        <label
                            htmlFor={`${queryPrefix}-category`}
                            className="text-[13px] font-semibold text-muted"
                        >
                            {t('lb.category')}
                        </label>
                        <Select
                            value={selected.category ?? ALL_OPTION}
                            onValueChange={(value) =>
                                visit({
                                    ...current,
                                    [`${queryPrefix}_category`]:
                                        value === ALL_OPTION ? null : value,
                                })
                            }
                        >
                            <SelectTrigger
                                id={`${queryPrefix}-category`}
                                className="min-w-56"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL_OPTION}>
                                    {t('lb.all')}
                                </SelectItem>
                                {categories.map((category) => (
                                    <SelectItem key={category} value={category}>
                                        {t(`props.group.${category}`)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                )}
            </div>

            {rows.length === 0 ? (
                <EmptyPanel message={t('lb.empty')} />
            ) : (
                <div
                    role="region"
                    aria-labelledby={titleId}
                    tabIndex={0}
                    className="overflow-x-auto rounded-md border border-border bg-surface"
                >
                    <Table
                        containerClassName="overflow-visible"
                        className="sm:min-w-[36rem]"
                    >
                        <TableHeader>
                            <TableRow className="hover:bg-transparent">
                                <TableHead className={cn(headClass, 'w-14')}>
                                    {t('lb.pos')}
                                </TableHead>
                                <TableHead className={headClass}>
                                    {t('lb.driver')}
                                </TableHead>
                                {showTrack ? (
                                    <TableHead
                                        className={cn(
                                            headClass,
                                            'hidden sm:table-cell',
                                        )}
                                    >
                                        {t('lb.circuit')}
                                    </TableHead>
                                ) : null}
                                <TableHead
                                    className={cn(
                                        headClass,
                                        'hidden sm:table-cell',
                                    )}
                                >
                                    {t('lb.carCol')}
                                </TableHead>
                                <TableHead
                                    className={cn(headClass, 'text-right')}
                                >
                                    {t('lb.time')}
                                </TableHead>
                                {showGap ? (
                                    <TableHead
                                        className={cn(
                                            headClass,
                                            'hidden text-right sm:table-cell',
                                        )}
                                    >
                                        {t('lb.gap')}
                                    </TableHead>
                                ) : null}
                                <TableHead
                                    className={cn(
                                        headClass,
                                        'hidden text-right sm:table-cell',
                                    )}
                                >
                                    {t('lb.date')}
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {rows.map((row) => (
                                <TableRow
                                    key={`${row.position}-${row.driver}`}
                                    className={cn(row.isYou && 'bg-tint')}
                                >
                                    <TableCell
                                        className={cn(
                                            cellClass,
                                            'font-display text-lg font-bold',
                                        )}
                                    >
                                        {row.position}
                                    </TableCell>
                                    <TableCell
                                        className={cn(
                                            cellClass,
                                            'w-full max-w-0 sm:w-auto sm:max-w-none',
                                        )}
                                    >
                                        <DriverName
                                            name={row.driver}
                                            hidden={row.hidden}
                                            isYou={row.isYou}
                                        />
                                        <span className="block truncate text-xs text-muted sm:hidden">
                                            {[
                                                showTrack ? row.track : null,
                                                row.car,
                                                showGap && row.gapMs
                                                    ? formatGap(row.gapMs)
                                                    : null,
                                                formatDate(
                                                    new Date(row.achievedAt),
                                                    locale,
                                                    {
                                                        day: 'numeric',
                                                        month: 'short',
                                                    },
                                                ),
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                    </TableCell>
                                    {showTrack ? (
                                        <TableCell
                                            className={cn(
                                                cellClass,
                                                'hidden sm:table-cell',
                                            )}
                                        >
                                            {row.track}
                                        </TableCell>
                                    ) : null}
                                    <TableCell
                                        className={cn(
                                            cellClass,
                                            'hidden text-muted sm:table-cell',
                                        )}
                                    >
                                        {row.car}
                                    </TableCell>
                                    <TableCell
                                        className={cn(
                                            cellClass,
                                            'text-right mono',
                                        )}
                                    >
                                        {formatLapTime(row.lapMs)}
                                    </TableCell>
                                    {showGap ? (
                                        <TableCell
                                            className={cn(
                                                cellClass,
                                                'hidden text-right mono text-muted sm:table-cell',
                                            )}
                                        >
                                            {row.gapMs === null ||
                                            row.gapMs === 0
                                                ? '—'
                                                : formatGap(row.gapMs)}
                                        </TableCell>
                                    ) : null}
                                    <TableCell
                                        className={cn(
                                            cellClass,
                                            'hidden text-right text-muted sm:table-cell',
                                        )}
                                    >
                                        {formatDate(
                                            new Date(row.achievedAt),
                                            locale,
                                            { day: 'numeric', month: 'short' },
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            )}

            <StatsPagination prefix="lb" only={only} pagination={pagination} />
        </div>
    );
}
