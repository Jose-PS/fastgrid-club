import { usePage } from '@inertiajs/react';
import * as english from '@/routes';
import * as spanish from '@/routes/es';
import * as englishProposals from '@/routes/proposals';
import * as spanishProposals from '@/routes/es/proposals';
import type { GameKey } from '@/types/proposals';
import type { RouteDefinition, RouteQueryOptions } from '@/wayfinder';

type GameRoute = (
    game?: GameKey,
    options?: RouteQueryOptions,
) => RouteDefinition<'get'>;

type GameRouteSource = (
    game: GameKey,
    options?: RouteQueryOptions,
) => RouteDefinition<'get'>;

type PublicRoutes = {
    home: typeof english.home;
    calendar: GameRoute;
    proposals: GameRoute;
    proposalsCreate: GameRoute;
    donate: typeof english.donate;
};

type LocaleRoutes = {
    home: typeof english.home;
    calendar: GameRouteSource;
    proposals: GameRouteSource;
    proposalsCreate: GameRouteSource;
    donate: typeof english.donate;
};

const ROUTES: Record<string, LocaleRoutes> = {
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
    const { locale, game: pageGame } = usePage<{
        locale: string;
        game?: GameKey;
    }>().props;
    const routes = ROUTES[locale] ?? ROUTES.en;
    const current: GameKey = pageGame ?? 'evo';

    return {
        home: routes.home,
        donate: routes.donate,
        calendar: (game, options) => routes.calendar(game ?? current, options),
        proposals: (game, options) =>
            routes.proposals(game ?? current, options),
        proposalsCreate: (game, options) =>
            routes.proposalsCreate(game ?? current, options),
    };
}
