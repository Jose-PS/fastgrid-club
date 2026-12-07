import { router, useForm, usePage } from '@inertiajs/react';
import { Plus, TriangleAlert, Trash2, Zap } from 'lucide-react';
import { useState } from 'react';
import {
    alertClass,
    sectionClass,
    sectionTitleClass,
    warningClass,
} from '@/components/account-styles';
import type { AccServerInfo } from '@/components/admin/acc-server-state';
import {
    Choice,
    Field,
    NumberField,
    PasswordField,
    checkboxClass,
} from '@/components/admin/server-override/fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Tabs } from '@/components/ui/tabs';
import { useT } from '@/hooks/use-t';
import {
    accFormFrom,
    accMaxSessions,
    accSessionTypes,
    accTabForError,
    accTabIds,
    countAccErrorsByTab,
    isAccServerOpen,
    newAccSession,
    toAccPayload,
} from '@/lib/acc-override-form';
import type {
    AccFormSource,
    AccOverrideForm,
    AccSessionForm,
    AccTabId,
} from '@/lib/acc-override-form';
import { formatDateTime } from '@/lib/datetime';
import { madridNow } from '@/lib/server-override-form';
import { buildTabUrl, readTabFromUrl, resolveTabId } from '@/lib/tab-query';
import { destroy, store } from '@/routes/admin/override/acc';

export type AccActiveOverride = {
    id: number;
    created_by: string | null;
    created_at: string | null;
    until: string | null;
};

export type AccOverrideData = {
    server: AccServerInfo;
    form: AccFormSource & { password_set: boolean };
    configError: string | null;
    override: AccActiveOverride | null;
    planningPaused: boolean;
    options: {
        tracks: { token: string; display: string; is_dlc: boolean }[];
        groups: { id: string; dlc: boolean }[];
    };
};

export function AccOverride({ acc }: { acc: AccOverrideData }) {
    const t = useT();
    const page = usePage<{ locale: string }>();
    const { locale } = page.props;
    const form = useForm<AccOverrideForm>(accFormFrom(acc.form));
    const [busy, setBusy] = useState(false);
    const [activeTab, setActiveTab] = useState<AccTabId>(
        () =>
            resolveTabId(
                accTabIds,
                readTabFromUrl(page.url, 'tab'),
            ) as AccTabId,
    );
    const data = form.data;
    const errors: Record<string, string | undefined> = form.errors;
    const open = isAccServerOpen(data, acc.form.password_set);
    const errorCounts = countAccErrorsByTab(
        Object.keys(errors).filter((key) => errors[key]),
    );

    const showTab = (id: AccTabId): void => {
        setActiveTab(id);
        window.history.replaceState(
            window.history.state,
            '',
            buildTabUrl(
                window.location.pathname +
                    window.location.search +
                    window.location.hash,
                'tab',
                id,
            ),
        );
    };

    const set = (patch: Partial<AccOverrideForm>): void => {
        form.clearErrors();
        form.setData({ ...data, ...patch });
    };

    const setSession = (index: number, patch: Partial<AccSessionForm>): void =>
        set({
            sessions: data.sessions.map((session, position) =>
                position === index ? { ...session, ...patch } : session,
            ),
        });

    const apply = (): void => {
        const players = acc.server.players;
        const confirmation =
            players === null
                ? t('admin.override.confirmApply')
                : t('admin.override.confirmApplyPlayers', { players });

        if (!window.confirm(confirmation)) {
            return;
        }

        form.transform((current) => toAccPayload(current));
        form.post(store(acc.server.id).url, {
            preserveScroll: true,
            onError: (serverErrors) => {
                const first = Object.keys(serverErrors).find(
                    (key) => key !== 'agent',
                );

                if (first !== undefined) {
                    showTab(accTabForError(first));
                }
            },
        });
    };

    const cut = (): void => {
        const players = acc.server.players;
        const confirmation =
            players === null
                ? t('admin.override.confirmCut')
                : t('admin.override.confirmCutPlayers', { players });

        if (!window.confirm(confirmation)) {
            return;
        }

        router.delete(destroy(acc.server.id).url, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });
    };

    const dateTime = (value: string): string =>
        formatDateTime(new Date(value), locale, {
            day: 'numeric',
            month: 'short',
        });

    const disabled = form.processing || busy;

    const groupLabel = (id: string): string => {
        const group = acc.options.groups.find((item) => item.id === id);

        return `${t(`admin.accOverride.group.${id}`)}${group?.dlc ? ' · DLC' : ''}`;
    };

    const trackLabel = (token: string): string => {
        const track = acc.options.tracks.find((item) => item.token === token);

        return track
            ? `${track.display}${track.is_dlc ? ' · DLC' : ''}`
            : token;
    };

    const serverTab = (
        <section aria-labelledby="acc-server" className={sectionClass}>
            <h2 id="acc-server" className={sectionTitleClass}>
                {t('admin.override.sectionServer')}
            </h2>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    label={t('admin.override.serverName')}
                    htmlFor="acc-name"
                    error={errors.server_name}
                >
                    <Input
                        id="acc-name"
                        maxLength={120}
                        value={data.server_name}
                        aria-invalid={errors.server_name ? true : undefined}
                        onChange={(event) =>
                            set({ server_name: event.target.value })
                        }
                    />
                </Field>
                <NumberField
                    id="acc-slots"
                    label={t('admin.override.maxPlayers')}
                    min={1}
                    max={110}
                    step={1}
                    value={data.max_car_slots}
                    error={errors.max_car_slots}
                    onChange={(max_car_slots) => set({ max_car_slots })}
                />
                <Choice
                    id="acc-track"
                    label={t('admin.accOverride.track')}
                    value={data.track}
                    values={acc.options.tracks.map((track) => track.token)}
                    labelFor={trackLabel}
                    error={errors.track}
                    onChange={(track) => set({ track })}
                />
                <Choice
                    id="acc-group"
                    label={t('admin.accOverride.carGroup')}
                    value={data.car_group}
                    values={acc.options.groups.map((group) => group.id)}
                    labelFor={groupLabel}
                    error={errors.car_group}
                    onChange={(car_group) => set({ car_group })}
                />
            </div>
            <PasswordField
                id="acc-password"
                label={t('admin.accOverride.password')}
                value={data.password}
                cleared={data.clear_password}
                hint={t(
                    acc.form.password_set
                        ? 'admin.accOverride.passwordKeep'
                        : 'admin.accOverride.passwordNone',
                )}
                error={errors.password}
                onChange={(password) => set({ password })}
                onClear={(clear_password) => set({ clear_password })}
            />
            {open ? (
                <p role="status" className={warningClass}>
                    <span className="inline-flex items-center gap-2">
                        <TriangleAlert className="size-4" aria-hidden="true" />
                        {t('admin.accOverride.openWarning')}
                    </span>
                </p>
            ) : null}
        </section>
    );

    const weatherTab = (
        <section aria-labelledby="acc-weather" className={sectionClass}>
            <h2 id="acc-weather" className={sectionTitleClass}>
                {t('admin.accOverride.weather')}
            </h2>
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <NumberField
                    id="acc-temp"
                    label={t('admin.accOverride.ambientTemp')}
                    min={0}
                    max={50}
                    step={1}
                    value={data.ambient_temp}
                    error={errors.ambient_temp}
                    onChange={(ambient_temp) => set({ ambient_temp })}
                />
                <NumberField
                    id="acc-cloud"
                    label={t('admin.accOverride.cloudLevel')}
                    min={0}
                    max={1}
                    step={0.1}
                    value={data.cloud_level}
                    error={errors.cloud_level}
                    onChange={(cloud_level) => set({ cloud_level })}
                />
                <NumberField
                    id="acc-rain"
                    label={t('admin.accOverride.rain')}
                    min={0}
                    max={1}
                    step={0.1}
                    value={data.rain}
                    error={errors.rain}
                    onChange={(rain) => set({ rain })}
                />
                <NumberField
                    id="acc-randomness"
                    label={t('admin.accOverride.weatherRandomness')}
                    min={0}
                    max={7}
                    step={1}
                    value={data.weather_randomness}
                    error={errors.weather_randomness}
                    onChange={(weather_randomness) =>
                        set({ weather_randomness })
                    }
                />
            </div>
        </section>
    );

    const sessionsTab = (
        <section aria-labelledby="acc-sessions" className={sectionClass}>
            <h2 id="acc-sessions" className={sectionTitleClass}>
                {t('admin.override.sectionSessions')}
            </h2>
            <div className="grid gap-4 sm:grid-cols-2">
                <NumberField
                    id="acc-prerace"
                    label={t('admin.accOverride.preRaceWaiting')}
                    min={30}
                    max={3600}
                    step={1}
                    value={data.pre_race_waiting_time_seconds}
                    error={errors.pre_race_waiting_time_seconds}
                    onChange={(pre_race_waiting_time_seconds) =>
                        set({ pre_race_waiting_time_seconds })
                    }
                />
                <NumberField
                    id="acc-overtime"
                    label={t('admin.accOverride.sessionOverTime')}
                    min={10}
                    max={3600}
                    step={1}
                    value={data.session_over_time_seconds}
                    error={errors.session_over_time_seconds}
                    onChange={(session_over_time_seconds) =>
                        set({ session_over_time_seconds })
                    }
                />
            </div>
            {errors.sessions ? (
                <p role="alert" className={alertClass}>
                    {errors.sessions}
                </p>
            ) : null}
            {data.sessions.map((session, index) => (
                <div
                    key={index}
                    className="grid gap-4 rounded-md border border-border p-4 sm:grid-cols-2 lg:grid-cols-6"
                >
                    <Choice
                        id={`acc-session-${index}-type`}
                        label={t('admin.accOverride.sessionType')}
                        value={session.session_type}
                        values={accSessionTypes}
                        labelFor={(value) =>
                            t(`admin.accOverride.sessionType.${value}`)
                        }
                        error={errors[`sessions.${index}.session_type`]}
                        onChange={(value) =>
                            setSession(index, {
                                session_type:
                                    value as AccSessionForm['session_type'],
                            })
                        }
                    />
                    <NumberField
                        id={`acc-session-${index}-duration`}
                        label={t('admin.accOverride.duration')}
                        min={1}
                        max={1440}
                        step={1}
                        value={session.session_duration_minutes}
                        error={
                            errors[`sessions.${index}.session_duration_minutes`]
                        }
                        onChange={(session_duration_minutes) =>
                            setSession(index, { session_duration_minutes })
                        }
                    />
                    <NumberField
                        id={`acc-session-${index}-hour`}
                        label={t('admin.accOverride.hourOfDay')}
                        min={0}
                        max={23}
                        step={1}
                        value={session.hour_of_day}
                        error={errors[`sessions.${index}.hour_of_day`]}
                        onChange={(hour_of_day) =>
                            setSession(index, { hour_of_day })
                        }
                    />
                    <NumberField
                        id={`acc-session-${index}-day`}
                        label={t('admin.accOverride.dayOfWeekend')}
                        min={1}
                        max={3}
                        step={1}
                        value={session.day_of_weekend}
                        error={errors[`sessions.${index}.day_of_weekend`]}
                        onChange={(day_of_weekend) =>
                            setSession(index, { day_of_weekend })
                        }
                    />
                    <NumberField
                        id={`acc-session-${index}-multiplier`}
                        label={t('admin.accOverride.timeMultiplier')}
                        min={0}
                        max={24}
                        step={1}
                        value={session.time_multiplier}
                        error={errors[`sessions.${index}.time_multiplier`]}
                        onChange={(time_multiplier) =>
                            setSession(index, { time_multiplier })
                        }
                    />
                    <div className="flex items-end">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={data.sessions.length <= 1}
                            onClick={() =>
                                set({
                                    sessions: data.sessions.filter(
                                        (_, position) => position !== index,
                                    ),
                                })
                            }
                        >
                            <Trash2 aria-hidden="true" />
                            {t('admin.accOverride.removeSession')}
                        </Button>
                    </div>
                </div>
            ))}
            <div>
                <Button
                    type="button"
                    variant="outline"
                    disabled={data.sessions.length >= accMaxSessions}
                    onClick={() =>
                        set({ sessions: [...data.sessions, newAccSession()] })
                    }
                >
                    <Plus aria-hidden="true" />
                    {t('admin.accOverride.addSession')}
                </Button>
            </div>
        </section>
    );

    const durationTab = (
        <section aria-labelledby="acc-duration" className={sectionClass}>
            <h2 id="acc-duration" className={sectionTitleClass}>
                {t('admin.override.sectionDuration')}
            </h2>
            <div
                role="radiogroup"
                aria-labelledby="acc-duration"
                className="flex flex-wrap gap-x-6"
            >
                <label className="flex min-h-11 items-center gap-2.5 text-sm">
                    <input
                        type="radio"
                        name="acc-duration"
                        className={checkboxClass}
                        checked={!data.until_enabled}
                        onChange={() => set({ until_enabled: false })}
                    />
                    {t('admin.override.indefinite')}
                </label>
                <label className="flex min-h-11 items-center gap-2.5 text-sm">
                    <input
                        type="radio"
                        name="acc-duration"
                        className={checkboxClass}
                        checked={data.until_enabled}
                        onChange={() => set({ until_enabled: true })}
                    />
                    {t('admin.override.untilDate')}
                </label>
            </div>
            {data.until_enabled ? (
                <div className="max-w-xs">
                    <Field
                        label={t('admin.override.untilLabel')}
                        htmlFor="acc-until"
                        error={errors.until}
                    >
                        <Input
                            id="acc-until"
                            type="datetime-local"
                            min={madridNow(new Date())}
                            value={data.until}
                            aria-invalid={errors.until ? true : undefined}
                            onChange={(event) =>
                                set({ until: event.target.value })
                            }
                        />
                    </Field>
                </div>
            ) : null}
        </section>
    );

    return (
        <form
            noValidate
            onSubmit={(event) => {
                event.preventDefault();
                apply();
            }}
            className="grid gap-5"
        >
            <div className="sticky top-16 z-20 -mx-4 grid gap-3 border-b border-border bg-bg px-4 py-3 md:-mx-8 md:px-8">
                <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
                    <div className="min-w-0">
                        <h1 className="font-display text-2xl leading-tight font-bold tracking-[-0.02em] md:text-3xl">
                            {t('admin.override.title')}
                        </h1>
                        <p className="truncate text-sm text-muted">
                            {acc.server.name}
                            {acc.server.last_applied?.at
                                ? ` · ${t('admin.accServer.lastApplied')}: ${formatDateTime(new Date(acc.server.last_applied.at), locale, { day: 'numeric', month: 'short' })}`
                                : ''}
                        </p>
                    </div>
                    <Button type="submit" disabled={disabled}>
                        <Zap aria-hidden="true" />
                        {t('admin.override.apply')}
                    </Button>
                </div>
                {acc.override ? (
                    <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-md border border-primary px-3.5 py-2 text-sm">
                        <p>
                            <span className="font-semibold">
                                {t('admin.override.activeTitle')}
                            </span>
                            <span className="text-muted">
                                {acc.override.created_at
                                    ? ` · ${t('admin.override.since')} ${dateTime(acc.override.created_at)}`
                                    : ''}
                                {' · '}
                                {t('admin.override.until')}{' '}
                                {acc.override.until
                                    ? dateTime(acc.override.until)
                                    : t('admin.override.indefinite')}
                            </span>
                        </p>
                        <Button
                            type="button"
                            variant="destructive"
                            size="sm"
                            disabled={disabled}
                            onClick={cut}
                        >
                            {t('admin.override.cut')}
                        </Button>
                    </div>
                ) : null}
                {acc.planningPaused ? (
                    <p role="status" className={warningClass}>
                        {t('admin.override.planningPaused')}
                    </p>
                ) : null}
                {errors.agent ? (
                    <p role="alert" className={alertClass}>
                        {errors.agent}
                    </p>
                ) : null}
                {acc.configError ? (
                    <p role="alert" className={warningClass}>
                        {acc.configError} {t('admin.override.defaultsUsed')}
                    </p>
                ) : null}
            </div>
            <Tabs
                label={t('admin.override.tabsLabel')}
                activeId={activeTab}
                onChange={(id) => setActiveTab(id as AccTabId)}
                queryKey="tab"
                items={[
                    {
                        id: 'server',
                        label: t('admin.override.sectionServer'),
                        badge: errorCounts.server,
                        indicatorLabel: t('admin.override.tabErrors'),
                        panel: serverTab,
                    },
                    {
                        id: 'weather',
                        label: t('admin.accOverride.weather'),
                        badge: errorCounts.weather,
                        indicatorLabel: t('admin.override.tabErrors'),
                        panel: weatherTab,
                    },
                    {
                        id: 'sessions',
                        label: t('admin.override.sectionSessions'),
                        status: String(data.sessions.length),
                        badge: errorCounts.sessions,
                        indicatorLabel: t('admin.override.tabErrors'),
                        panel: sessionsTab,
                    },
                    {
                        id: 'duration',
                        label: t('admin.override.tabDuration'),
                        status:
                            data.until_enabled && data.until
                                ? data.until.replace('T', ' ')
                                : t('admin.override.indefinite'),
                        badge: errorCounts.duration,
                        indicatorLabel: t('admin.override.tabErrors'),
                        panel: durationTab,
                    },
                ]}
            />
        </form>
    );
}
