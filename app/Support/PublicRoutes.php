<?php

declare(strict_types=1);

namespace App\Support;

use BackedEnum;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class PublicRoutes
{
    public const string ALTERNATE_LOCALE = 'es';

    public const string DEFAULT_LOCALE = 'en';

    /**
     * @var array<int, string>
     */
    public const array NAMES = ['home', 'game', 'calendar', 'proposals', 'proposals.create', 'donate'];

    public static function name(string $baseName, ?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === self::ALTERNATE_LOCALE ? self::ALTERNATE_LOCALE.'.'.$baseName : $baseName;
    }

    public static function baseName(?string $routeName): ?string
    {
        if ($routeName === null) {
            return null;
        }

        return str_starts_with($routeName, self::ALTERNATE_LOCALE.'.') ? substr($routeName, strlen(self::ALTERNATE_LOCALE) + 1) : $routeName;
    }

    public static function isPublic(?string $routeName): bool
    {
        return in_array(self::baseName($routeName), self::NAMES, true);
    }

    public static function localeOf(?string $routeName): ?string
    {
        if (! self::isPublic($routeName)) {
            return null;
        }

        return str_starts_with((string) $routeName, self::ALTERNATE_LOCALE.'.') ? self::ALTERNATE_LOCALE : self::DEFAULT_LOCALE;
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    public static function path(string $baseName, ?string $locale = null, array $parameters = []): string
    {
        return route(self::name($baseName, $locale), self::scalar($parameters), absolute: false);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    public static function url(string $baseName, ?string $locale = null, array $parameters = []): string
    {
        return rtrim(config()->string('app.url'), '/').self::path($baseName, $locale, $parameters);
    }

    /**
     * @return array<string, string>
     */
    public static function currentParameters(?Route $route = null): array
    {
        $route ??= request()->route();

        return $route instanceof Route ? self::scalar($route->parameters()) : [];
    }

    /**
     * @return array{baseName: string, locale: string, parameters: array<string, string>, query: string}|null
     */
    public static function matchReferer(Request $request): ?array
    {
        $referer = $request->headers->get('referer');
        $parts = is_string($referer) ? parse_url($referer) : false;

        if (! is_array($parts) || ! isset($parts['path'])) {
            return null;
        }

        try {
            $route = app('router')->getRoutes()->match(Request::create('/'.trim($parts['path'], '/')));
        } catch (HttpExceptionInterface) {
            return null;
        }

        $locale = self::localeOf($route->getName());

        if ($locale === null) {
            return null;
        }

        return [
            'baseName' => (string) self::baseName($route->getName()),
            'locale' => $locale,
            'parameters' => self::currentParameters($route),
            'query' => isset($parts['query']) ? '?'.$parts['query'] : '',
        ];
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, string>
     */
    private static function scalar(array $parameters): array
    {
        return array_map(fn (mixed $value): string => $value instanceof BackedEnum ? (string) $value->value : (string) $value, $parameters);
    }

    public static function localeFromReferer(Request $request): string
    {
        return self::matchReferer($request)['locale'] ?? app()->getLocale();
    }
}
