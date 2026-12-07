import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { sectionClass, sectionTitleClass } from '@/components/account-styles';
import type { LastCatalogSync } from '@/components/admin/server-types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useT } from '@/hooks/use-t';
import { formatDateTime } from '@/lib/datetime';
import { showToast } from '@/lib/toast';
import { sync } from '@/routes/admin/catalog';

export type AccCatalogData = {
    slug: string;
    last_sync: LastCatalogSync | null;
    tracks: {
        id: number;
        token: string;
        display: string;
        max_pit_slot: number;
        is_dlc: boolean;
        active: boolean;
    }[];
};

const headClass =
    'px-3 text-xs font-semibold tracking-[0.06em] text-muted uppercase';

export function AccCatalog({ acc }: { acc: AccCatalogData }) {
    const t = useT();
    const { locale } = usePage<{ locale: string }>().props;
    const [syncing, setSyncing] = useState(false);

    const runSync = (): void => {
        if (!window.confirm(t('admin.catalog.syncConfirm'))) {
            return;
        }

        router.post(
            sync({ query: { server: acc.slug } }).url,
            {},
            {
                preserveScroll: true,
                onStart: () => setSyncing(true),
                onFinish: () => setSyncing(false),
                onError: (errors) =>
                    showToast({
                        type: 'error',
                        message: Object.values(errors)[0] ?? '',
                    }),
            },
        );
    };

    return (
        <div className="grid gap-7">
            <section
                aria-labelledby="acc-catalog-sync"
                className={sectionClass}
            >
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="acc-catalog-sync" className={sectionTitleClass}>
                        {t('admin.catalog.lastSyncTitle')}
                    </h2>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={syncing}
                        onClick={runSync}
                    >
                        {syncing
                            ? t('admin.catalog.syncing')
                            : t('admin.catalog.syncNow')}
                    </Button>
                </div>
                <p role="status" className="text-sm text-muted">
                    {acc.last_sync === null
                        ? t('admin.catalog.lastSyncNever')
                        : `${t('admin.catalog.lastSyncAt', {
                              date: formatDateTime(
                                  new Date(acc.last_sync.finished_at),
                                  locale,
                                  { day: 'numeric', month: 'short' },
                              ),
                          })} · ${t('admin.catalog.syncTracks', {
                              created: acc.last_sync.tracks.created,
                              updated: acc.last_sync.tracks.updated,
                              deactivated: acc.last_sync.tracks.deactivated,
                          })}`}
                </p>
            </section>
            <section
                aria-labelledby="acc-catalog-tracks"
                className={sectionClass}
            >
                <h2 id="acc-catalog-tracks" className={sectionTitleClass}>
                    {t('admin.catalog.tracks')} ({acc.tracks.length})
                </h2>
                {acc.tracks.length === 0 ? (
                    <p role="status" className="text-sm text-muted">
                        {t('admin.accCatalog.empty')}
                    </p>
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className={headClass}>
                                    {t('admin.accCatalog.circuit')}
                                </TableHead>
                                <TableHead className={headClass}>
                                    {t('admin.accCatalog.slots')}
                                </TableHead>
                                <TableHead className={headClass}>
                                    {t('admin.accCatalog.status')}
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {acc.tracks.map((track) => (
                                <TableRow key={track.id}>
                                    <TableCell className="px-3 py-2.5 font-semibold">
                                        {track.display}
                                        {track.is_dlc ? (
                                            <Badge
                                                variant="outline"
                                                className="ml-2"
                                            >
                                                DLC
                                            </Badge>
                                        ) : null}
                                    </TableCell>
                                    <TableCell className="px-3 py-2.5">
                                        {track.max_pit_slot}
                                    </TableCell>
                                    <TableCell className="px-3 py-2.5">
                                        {track.active
                                            ? t('admin.catalog.active')
                                            : t('admin.catalog.inactive')}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </section>
        </div>
    );
}
