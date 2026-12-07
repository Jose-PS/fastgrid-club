import { sectionClass, sectionTitleClass } from '@/components/account-styles';
import { Badge } from '@/components/ui/badge';
import { useT } from '@/hooks/use-t';
import { formatDateTime } from '@/lib/datetime';

export type AccServerInfo = {
    id: number;
    slug: string;
    name: string;
    is_active: boolean;
    running: boolean | null;
    state: string | null;
    players: number | null;
    last_exit_code: number | null;
    error: string | null;
    last_applied: { at: string | null; by: string | null } | null;
};

export function AccServerState({
    acc,
    locale,
}: {
    acc: AccServerInfo;
    locale: string;
}) {
    const t = useT();
    const unknown = t('admin.servers.unknown');

    return (
        <section aria-labelledby="acc-state-title" className={sectionClass}>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 id="acc-state-title" className={sectionTitleClass}>
                    {acc.name}
                </h2>
                <div className="flex flex-wrap items-center gap-2">
                    {acc.is_active ? null : (
                        <Badge variant="secondary">
                            {t('admin.serverTabs.inactive')}
                        </Badge>
                    )}
                    <Badge
                        variant={
                            acc.running === true ? 'default' : 'destructive'
                        }
                    >
                        {t(
                            acc.running === null
                                ? 'admin.accServer.unreachable'
                                : acc.running
                                  ? 'admin.accServer.running'
                                  : 'admin.accServer.stopped',
                        )}
                    </Badge>
                </div>
            </div>
            {acc.error ? (
                <p role="alert" className="text-sm text-err">
                    {acc.error}
                </p>
            ) : null}
            <dl className="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <dt className="text-muted">{t('admin.servers.players')}</dt>
                    <dd className="font-semibold">{acc.players ?? unknown}</dd>
                </div>
                <div>
                    <dt className="text-muted">{t('admin.accServer.state')}</dt>
                    <dd className="font-semibold">{acc.state ?? unknown}</dd>
                </div>
                <div>
                    <dt className="text-muted">
                        {t('admin.accServer.lastApplied')}
                    </dt>
                    <dd className="font-semibold">
                        {acc.last_applied?.at
                            ? `${formatDateTime(new Date(acc.last_applied.at), locale, { day: 'numeric', month: 'short' })}${acc.last_applied.by ? ` · ${acc.last_applied.by}` : ''}`
                            : t('admin.servers.never')}
                    </dd>
                </div>
            </dl>
        </section>
    );
}
