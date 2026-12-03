import { usePage } from '@inertiajs/react';
import * as english from '@/routes';
import * as spanish from '@/routes/es';
import * as englishProposals from '@/routes/proposals';
import * as spanishProposals from '@/routes/es/proposals';

type PublicRoutes = {
    home: typeof english.home;
    calendar: typeof english.calendar;
    proposals: typeof english.proposals;
    proposalsCreate: typeof englishProposals.create;
    donate: typeof english.donate;
};

const ROUTES: Record<string, PublicRoutes> = {
    es: {
        home: spanish.home,
        calendar: spanish.calendar,
        proposals: spanish.proposals,
        proposalsCreate: spanishProposals.create,
        donate: spanish.donate,
    },
    en: {
        home: english.home,
        calendar: english.calendar,
        proposals: english.proposals,
        proposalsCreate: englishProposals.create,
        donate: english.donate,
    },
};

export function usePublicRoutes(): PublicRoutes {
    const { locale } = usePage<{ locale: string }>().props;

    return ROUTES[locale] ?? ROUTES.en;
}
