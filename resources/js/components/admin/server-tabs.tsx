import type { ReactNode } from 'react';
import { Tabs } from '@/components/ui/tabs';
import { useT } from '@/hooks/use-t';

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

    return (
        <Tabs
            label={t('admin.serverTabs.label')}
            queryKey="server"
            activeId={servers.selected ?? undefined}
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
