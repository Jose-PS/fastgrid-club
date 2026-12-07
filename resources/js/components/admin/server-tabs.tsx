import { router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Tabs } from '@/components/ui/tabs';
import { useT } from '@/hooks/use-t';
import { buildServerUrl } from '@/lib/tab-query';

export type ServerTabItem = {
    slug: string;
    game: 'evo' | 'acc';
    is_active: boolean;
};

export type ServerTabsData = {
    items: ServerTabItem[];
    selected: string | null;
};

export function ServerTabs({
    servers,
    children,
}: {
    servers: ServerTabsData;
    children: ReactNode;
}) {
    const t = useT();

    if (servers.items.length < 2) {
        return <>{children}</>;
    }

    const select = (slug: string): void =>
        router.get(
            buildServerUrl(
                window.location.pathname + window.location.search,
                slug,
            ),
            {},
            { preserveScroll: true },
        );

    return (
        <Tabs
            label={t('admin.serverTabs.label')}
            activeId={servers.selected ?? undefined}
            onChange={select}
            items={servers.items.map((item) => ({
                id: item.slug,
                label: t(`admin.serverTabs.game.${item.game}`),
                status: item.is_active
                    ? undefined
                    : t('admin.serverTabs.inactive'),
                panel: item.slug === servers.selected ? children : null,
            }))}
        />
    );
}
