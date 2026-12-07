import { DriverName } from '@/components/home/driver-name';
import { useT } from '@/hooks/use-t';
import { formatLapTime } from '@/lib/lap-time';
import type { LiveDriver } from '@/lib/server-status';

const headClass =
    'px-2 py-1.5 text-left text-xs font-semibold tracking-[0.06em] text-muted uppercase';

function lap(milliseconds: number | null): string {
    return milliseconds === null ? '—' : formatLapTime(milliseconds);
}

export function LiveDrivers({ drivers }: { drivers: LiveDriver[] }) {
    const t = useT();

    if (drivers.length === 0) {
        return null;
    }

    return (
        <div className="grid gap-2 rounded-md border border-border bg-bg p-4">
            <h3 className="text-xs font-semibold tracking-[0.07em] text-muted uppercase">
                {t('game.live.title')}
            </h3>
            <div className="overflow-x-auto">
                <table className="w-full min-w-[26rem] text-sm">
                    <thead>
                        <tr>
                            <th className={headClass}>
                                {t('game.live.driver')}
                            </th>
                            <th className={headClass}>{t('game.live.car')}</th>
                            <th className={`${headClass} text-right`}>
                                {t('game.live.laps')}
                            </th>
                            <th className={`${headClass} text-right`}>
                                {t('game.live.last')}
                            </th>
                            <th className={`${headClass} text-right`}>
                                {t('game.live.best')}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {drivers.map((driver, index) => (
                            <tr
                                key={`${index}-${driver.name}`}
                                className="border-t border-border"
                            >
                                <td className="px-2 py-1.5">
                                    <DriverName
                                        name={driver.name}
                                        hidden={driver.hidden}
                                        isYou={false}
                                    />
                                </td>
                                <td className="px-2 py-1.5 text-muted">
                                    {driver.car}
                                </td>
                                <td className="px-2 py-1.5 text-right mono">
                                    {driver.laps}
                                </td>
                                <td className="px-2 py-1.5 text-right mono">
                                    {lap(driver.lastLapMs)}
                                </td>
                                <td className="px-2 py-1.5 text-right mono">
                                    {lap(driver.bestLapMs)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}
