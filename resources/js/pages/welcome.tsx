import { Head } from '@inertiajs/react';
import { DonationBlock } from '@/components/donations/donation-block';
import { DiscordInvite } from '@/components/home/discord-invite';
import { GameSummary } from '@/components/home/game-summary';
import type { GameSummaryData } from '@/components/home/game-summary';
import { useT } from '@/hooks/use-t';
import type { Donation } from '@/lib/donation';
import { cn } from '@/lib/utils';

export default function Welcome({
    games,
    donation,
}: {
    games: GameSummaryData[];
    donation: Donation | null;
}) {
    const t = useT();

    return (
        <>
            <Head title={`FastGrid - ${t('hero.h1')}`} />
            <div className="grid gap-14">
                <section
                    aria-labelledby="hero-title"
                    className="relative overflow-hidden rounded-lg border border-border bg-surface px-4.5 py-5.5 md:p-10"
                >
                    <div
                        aria-hidden="true"
                        className="hero-grid-lines pointer-events-none absolute inset-0"
                    />
                    <div className="relative">
                        <p className="mb-3.5 text-[13px] font-semibold tracking-[0.02em] text-muted">
                            {t('hero.kicker')}
                        </p>
                        <h1
                            id="hero-title"
                            className="mb-3.5 font-display text-[clamp(2.25rem,7.4vw,3.75rem)] leading-[1.02] font-bold tracking-[-0.035em] text-balance"
                        >
                            {t('hero.h1')}
                        </h1>
                        <p className="max-w-[46ch] text-muted">
                            {t('hero.lede')}
                        </p>
                    </div>
                </section>

                <div
                    className={cn(
                        'grid gap-6',
                        games.length > 1 && 'lg:grid-cols-2',
                    )}
                >
                    {games.map((summary) => (
                        <GameSummary key={summary.game} summary={summary} />
                    ))}
                </div>

                <DiscordInvite />

                {donation !== null ? (
                    <DonationBlock donation={donation} />
                ) : null}
            </div>
        </>
    );
}
