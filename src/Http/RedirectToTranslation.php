<?php

namespace Enes\TranslatedRoutes\Http;

use Enes\TranslatedRoutes\TranslatedRoutes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\URL;

/**
 * 301 from a previous translation of a URI to the current one, keeping parameters and query string.
 */
class RedirectToTranslation
{
    public function __invoke(Request $request): RedirectResponse
    {
        /** @var Route $route */
        $route = $request->route();
        $target = new Route(['GET'], (string) $route->getAction(TranslatedRoutes::ACTION_REDIRECT), []);

        $url = URL::toRoute($target, TranslatedRoutes::uriParameters($route), true);
        $query = $request->getQueryString();

        return new RedirectResponse($query ? "{$url}?{$query}" : $url, 301);
    }
}
