<?php

namespace Enes\TranslatedRoutes\Middleware;

use Closure;
use Enes\TranslatedRoutes\Facades\TranslatedRoutes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Inertia\Inertia;
use Inertia\OnceProp;
use Symfony\Component\HttpFoundation\Response;

class ShareInertiaData
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! class_exists(Inertia::class)) {
            return $next($request);
        }

        // Changes with every page: lazy, so partial reloads that skip it never compute it.
        Inertia::share('locale', fn () => [
            'current' => App::getLocale(),
            'alternates' => TranslatedRoutes::alternates(),
        ]);

        // The same on every page: sent on the first visit only where Inertia supports once props.
        $locales = fn () => [
            'default' => TranslatedRoutes::defaultLocale(),
            'supported' => array_map(
                fn (string $code) => [
                    'code' => $code,
                    'name' => TranslatedRoutes::getSupportedLocales()[$code]['name'] ?? $code,
                    'native' => TranslatedRoutes::getSupportedLocales()[$code]['native'] ?? $code,
                ],
                TranslatedRoutes::locales(),
            ),
        ];

        class_exists(OnceProp::class) ? Inertia::shareOnce('locales', $locales) : Inertia::share('locales', $locales);

        return $next($request);
    }
}
