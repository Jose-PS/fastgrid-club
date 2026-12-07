<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Game;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route;

class PageMeta
{
    private const PAGES = [
        'home' => ['title' => null, 'description' => 'meta.home.description'],
        'game' => ['title' => 'home.title', 'description' => 'home.description'],
        'calendar' => ['title' => 'calendar.title', 'description' => 'calendar.description'],
        'proposals' => ['title' => 'proposals.title', 'description' => 'proposals.description'],
        'proposals.create' => ['title' => 'proposalsCreate.title', 'description' => 'proposalsCreate.description'],
        'donate' => ['title' => 'donate.pageTitle', 'description' => 'meta.donate.description'],
        'login' => ['title' => 'login.title', 'description' => 'meta.login.description'],
    ];

    private const OG_LOCALES = [
        'es' => 'es_ES',
        'en' => 'en_US',
    ];

    private const GAME_PAGES = ['game', 'calendar', 'proposals', 'proposals.create'];

    /**
     * @return array<int, string>
     */
    public static function sitemapRoutes(): array
    {
        return ['home'];
    }

    /**
     * @return array<int, string>
     */
    public static function sitemapGameRoutes(): array
    {
        return ['game', 'calendar', 'proposals'];
    }

    public static function isGamePage(string $routeName): bool
    {
        return in_array($routeName, self::GAME_PAGES, true);
    }

    public function appName(): string
    {
        return config()->string('app.name');
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    public function absoluteUrl(string $routeName, ?string $locale = null, array $parameters = []): string
    {
        if (PublicRoutes::isPublic($routeName)) {
            return PublicRoutes::url((string) PublicRoutes::baseName($routeName), $locale, $parameters);
        }

        return rtrim(config()->string('app.url'), '/').route($routeName, absolute: false);
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, string>
     */
    public function alternates(string $routeName, array $parameters = []): array
    {
        return [
            'en' => $this->absoluteUrl($routeName, 'en', $parameters),
            'es' => $this->absoluteUrl($routeName, 'es', $parameters),
            'x-default' => $this->absoluteUrl($routeName, 'en', $parameters),
        ];
    }

    public function imageUrl(): string
    {
        return rtrim(config()->string('app.url'), '/').'/og-image.png';
    }

    public function title(?string $routeName, ?Game $game = null): string
    {
        if ($routeName === null || ! isset(self::PAGES[$routeName])) {
            return $this->appName();
        }

        $key = $this->key($routeName, 'title', $game);

        if ($key === null) {
            return $this->appName().' - '.__('hero.h1');
        }

        return __($key).' - '.$this->appName();
    }

    public function currentRouteName(): ?string
    {
        return Route::currentRouteName();
    }

    public function currentGame(): ?Game
    {
        return Game::tryFrom(PublicRoutes::currentParameters()['game'] ?? '');
    }

    /** Game pages read their copy from meta.{game}.*, the rest from the key as is. */
    private function key(string $routeName, string $field, ?Game $game): ?string
    {
        $key = self::PAGES[$routeName][$field];

        return self::isGamePage($routeName) && $key !== null ? 'meta.'.($game ?? Game::Evo)->value.'.'.$key : $key;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function forRoute(?string $routeName): ?array
    {
        $routeName = PublicRoutes::baseName($routeName);

        if ($routeName === null || ! isset(self::PAGES[$routeName])) {
            return null;
        }

        $locale = app()->getLocale();
        $isHome = $routeName === 'home';
        $game = self::isGamePage($routeName) ? ($this->currentGame() ?? Game::Evo) : null;
        $parameters = $game === null ? [] : ['game' => $game];
        $title = $this->title($routeName, $game);
        $description = __((string) $this->key($routeName, 'description', $game));

        return [
            'title' => $title,
            'description' => $description,
            'canonical' => $this->absoluteUrl($routeName, $locale, $parameters),
            'alternates' => PublicRoutes::isPublic($routeName) ? $this->alternates($routeName, $parameters) : [],
            'siteName' => $this->appName(),
            'locale' => self::OG_LOCALES[$locale] ?? self::OG_LOCALES['en'],
            'image' => $this->imageUrl(),
            'twitterSite' => config()->string('mvp.brand.social_handle') ?: null,
            'ogDescription' => $isHome ? __('hero.h1') : $description,
            'jsonLd' => match ($routeName) {
                'home' => app(StructuredData::class)->home($locale),
                'calendar' => app(StructuredData::class)->calendar($locale, CarbonImmutable::now(), $game ?? Game::Evo),
                default => null,
            },
        ];
    }
}
