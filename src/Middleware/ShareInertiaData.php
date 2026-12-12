<?php

namespace Enes\TranslatedRoutes\Middleware;

use Closure;
use Enes\TranslatedRoutes\Facades\TranslatedRoutes;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class ShareInertiaData
{
    public function handle(Request $request, Closure $next): Response
    {
        if (class_exists(Inertia::class)) {
            Inertia::share([
                'locale' => fn () => TranslatedRoutes::getLocaleData(),
            ]);
        }

        return $next($request);
    }
}
