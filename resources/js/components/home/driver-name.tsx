import { Badge } from '@/components/ui/badge';
import { useT } from '@/hooks/use-t';
import { cn } from '@/lib/utils';

export function DriverName({
    name,
    hidden,
    isYou,
}: {
    name: string;
    hidden: boolean;
    isYou: boolean;
}) {
    const t = useT();

    return (
        <span className="inline-flex max-w-full min-w-0 items-center gap-2">
            <span
                className={cn(
                    'min-w-0 truncate',
                    hidden && 'text-muted italic',
                )}
            >
                {name}
            </span>
            {isYou ? <Badge>{t('lb.you')}</Badge> : null}
        </span>
    );
}
