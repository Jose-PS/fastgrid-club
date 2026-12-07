<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\PublicRoutes;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectToBrowserLocale
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $routeName = $request->route()?->getName();

        if (! PublicRoutes::isPublic($routeName) || PublicRoutes::localeOf($routeName) !== PublicRoutes::DEFAULT_LOCALE) {
            return $next($request);
        }

        $response = $this->shouldRedirect($request)
            ? redirect()->to($this->spanishUrl($request, (string) PublicRoutes::baseName($routeName)))
            : $next($request);

        $response->headers->set('Vary', implode(', ', array_unique([...$response->getVary(), 'Accept-Language', 'Cookie'])));

        return $response;
    }

    private function shouldRedirect(Request $request): bool
    {
        if (! $request->isMethod('GET') || $request->headers->has('X-Inertia') || $this->hasSavedPreference($request)) {
            return false;
        }

        foreach ($request->getLanguages() as $language) {
            $primary = strtolower(explode('_', $language)[0]);

            if (in_array($primary, config('mvp.locales'), true)) {
                return $primary === PublicRoutes::ALTERNATE_LOCALE;
            }
        }

        return false;
    }

    private function hasSavedPreference(Request $request): bool
    {
        foreach ([$request->user()?->locale, $request->cookie('locale')] as $candidate) {
            if (is_string($candidate) && in_array($candidate, config('mvp.locales'), true)) {
                return true;
            }
        }

        return false;
    }

    private function spanishUrl(Request $request, string $baseName): string
    {
        $query = $request->getQueryString();

        return PublicRoutes::path($baseName, PublicRoutes::ALTERNATE_LOCALE, PublicRoutes::currentParameters()).($query === null ? '' : '?'.$query);
    }
}
