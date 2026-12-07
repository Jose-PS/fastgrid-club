import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Check } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { gameKickerClass, sectionClass } from '@/components/account-styles';
import { AccProposalForm } from '@/components/proposals/acc-proposal-form';
import { CarPicker } from '@/components/proposals/car-picker';
import { LockBlock } from '@/components/proposals/lock-block';
import { SelectionSummary } from '@/components/proposals/selection-summary';
import { Tabs } from '@/components/ui/tabs';
import { TrackPicker } from '@/components/proposals/track-picker';
import { usePublicRoutes } from '@/hooks/use-public-routes';
import { useT } from '@/hooks/use-t';
import { formatDate } from '@/lib/datetime';
import { hasValidCarCount } from '@/lib/proposal-form';
import { store } from '@/routes/proposals';
import type {
    AccProposalOptions,
    Catalog,
    CatalogCar,
    CatalogTrack,
    CatalogViewer,
    GameKey,
    ProposalWeek,
} from '@/types/proposals';

const SHORT_DATE: Intl.DateTimeFormatOptions = {
    day: 'numeric',
    month: 'short',
};

const DAY_MS = 86400000;

function weekRange(week: ProposalWeek, locale: string): string {
    const first = new Date(week.startsAt);
    const last = new Date(new Date(week.endsAt).getTime() - DAY_MS);

    return `${formatDate(first, locale, SHORT_DATE)} – ${formatDate(last, locale, SHORT_DATE)}`;
}

type NewProposalProps = {
    game: GameKey;
    week: ProposalWeek | null;
    viewer: CatalogViewer;
    catalog?: Catalog;
    options?: AccProposalOptions;
};

export default function NewProposal({
    game,
    week,
    viewer,
    catalog,
    options,
}: NewProposalProps) {
    if (game === 'acc' && options) {
        return <AccNewProposal week={week} viewer={viewer} options={options} />;
    }

    return catalog ? (
        <EvoNewProposal week={week} viewer={viewer} catalog={catalog} />
    ) : null;
}

function ClosedNotice({
    week,
    viewer,
}: {
    week: ProposalWeek | null;
    viewer: CatalogViewer;
}) {
    const t = useT();
    const isOpen = week?.isOpen === true;

    return (
        <section className={sectionClass}>
            {viewer.state !== 'ready' && isOpen ? (
                <LockBlock state={viewer.state} />
            ) : (
                <p role="status" className="text-muted">
                    {week === null
                        ? t('props.noWeek')
                        : !isOpen
                          ? t('props.closed')
                          : t('props.quota')}
                </p>
            )}
        </section>
    );
}

function PageHeader({
    game,
    week,
    title,
    sub,
}: {
    game: GameKey;
    week: ProposalWeek | null;
    title: string;
    sub: string;
}) {
    const t = useT();
    const { proposals } = usePublicRoutes();
    const { locale } = usePage<{ locale: string }>().props;

    return (
        <>
            <Head title={t(`meta.${game}.proposalsCreate.title`)} />
            <div className="grid gap-2">
                <Link
                    href={proposals().url}
                    className="inline-flex min-h-11 items-center gap-2 justify-self-start text-sm font-semibold text-muted transition-colors duration-150 ease-out hover:text-fg"
                >
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    {t('props.back')}
                </Link>
                <p className={gameKickerClass}>{t(`game.${game}`)}</p>
                <h1 className="font-display text-[clamp(2rem,6vw,2.75rem)] leading-[1.05] font-bold tracking-[-0.03em]">
                    {title}
                </h1>
                <p className="text-muted">
                    {sub}
                    {week
                        ? ` ${t('props.sub', { range: weekRange(week, locale) })}`
                        : ''}
                </p>
            </div>
        </>
    );
}

function AccNewProposal({
    week,
    viewer,
    options,
}: {
    week: ProposalWeek | null;
    viewer: CatalogViewer;
    options: AccProposalOptions;
}) {
    const t = useT();
    const canSubmit =
        week?.isOpen === true &&
        viewer.state === 'ready' &&
        !viewer.proposalLimitReached;

    return (
        <div className="grid grid-cols-[minmax(0,1fr)] gap-6">
            <PageHeader
                game="acc"
                week={week}
                title={t('props.newAccTitle')}
                sub={t('props.newAccSub')}
            />
            {canSubmit ? (
                <section className={sectionClass}>
                    <AccProposalForm
                        options={options}
                        idPrefix="new-proposal"
                    />
                </section>
            ) : (
                <ClosedNotice week={week} viewer={viewer} />
            )}
        </div>
    );
}

function EvoNewProposal({
    week,
    viewer,
    catalog,
}: {
    week: ProposalWeek | null;
    viewer: CatalogViewer;
    catalog: Catalog;
}) {
    const t = useT();
    const form = useForm<{ track_id: number | null; cars: number[] }>({
        track_id: null,
        cars: [],
    });
    const [activeTab, setActiveTab] = useState('tab-track');
    const isOpen = week?.isOpen === true;
    const canSubmit =
        isOpen && viewer.state === 'ready' && !viewer.proposalLimitReached;
    const errors: Record<string, string | undefined> = form.errors;
    const messages = [
        errors.track_id,
        errors.cars ?? errors['cars.0'],
        errors.proposal,
    ].filter((message): message is string => message !== undefined);
    const track: CatalogTrack | null =
        catalog.tracks.find((item) => item.id === form.data.track_id) ?? null;
    const cars = form.data.cars
        .map((carId) => catalog.cars.find((car) => car.id === carId))
        .filter((car): car is CatalogCar => car !== undefined);

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (form.data.track_id === null) {
            form.setError('track_id', t('props.errTrack'));

            return;
        }

        if (!hasValidCarCount(form.data.cars)) {
            form.setError('cars', t('props.errCars'));

            return;
        }

        form.clearErrors();
        form.post(store({ game: 'evo' }).url, { preserveScroll: true });
    };

    return (
        <>
            <div className="grid grid-cols-[minmax(0,1fr)] gap-6">
                <PageHeader
                    game="evo"
                    week={week}
                    title={t('props.newTitle')}
                    sub={t('props.newSub')}
                />

                {canSubmit ? (
                    <form
                        onSubmit={submit}
                        noValidate
                        aria-label={t('props.selection')}
                        className="sticky top-[calc(4rem+1px+env(safe-area-inset-top,0px))] z-20 rounded-md border border-border-strong bg-surface p-2.5"
                    >
                        <SelectionSummary
                            track={track}
                            cars={cars}
                            errors={messages}
                            processing={form.processing}
                            onRemoveTrack={() => form.setData('track_id', null)}
                            onRemoveCar={(carId) =>
                                form.setData(
                                    'cars',
                                    form.data.cars.filter((id) => id !== carId),
                                )
                            }
                        />
                    </form>
                ) : null}
                <Tabs
                    label={t('props.tabs')}
                    activeId={activeTab}
                    onChange={setActiveTab}
                    items={[
                        {
                            id: 'tab-track',
                            label: t('props.circuit'),
                            status:
                                canSubmit && track ? (
                                    <>
                                        <Check
                                            className="size-3 flex-none"
                                            aria-hidden="true"
                                        />
                                        <span className="truncate">
                                            {track.display}
                                        </span>
                                    </>
                                ) : null,
                            panel: (
                                <TrackPicker
                                    catalog={catalog}
                                    selectedId={form.data.track_id}
                                    selectable={canSubmit}
                                    onNext={() => setActiveTab('tab-cars')}
                                    onChange={(trackId) => {
                                        form.clearErrors('track_id');
                                        form.setData('track_id', trackId);
                                    }}
                                />
                            ),
                        },
                        {
                            id: 'tab-cars',
                            label: t('props.cars'),
                            status: canSubmit ? `${cars.length}` : null,
                            panel: (
                                <CarPicker
                                    catalog={catalog}
                                    selectedIds={form.data.cars}
                                    selectable={canSubmit}
                                    onChange={(carIds) => {
                                        form.clearErrors('cars');
                                        form.setData('cars', carIds);
                                    }}
                                />
                            ),
                        },
                    ]}
                />

                {!canSubmit ? (
                    <ClosedNotice week={week} viewer={viewer} />
                ) : null}
            </div>
        </>
    );
}
