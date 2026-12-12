<?php

use Enes\TranslatedRoutes\Facades\TranslatedRoutes;

if (! function_exists('non_localized_url')) {
    function non_localized_url(string $url): string
    {
        return TranslatedRoutes::getNonLocalizedUrl($url);
    }
}

if (! function_exists('localized_route')) {
    /**
     * @param  mixed  $parameters
     */
    function localized_route(string $name, $parameters = [], ?string $locale = null, bool $absolute = true): string
    {
        return TranslatedRoutes::localizedRoute($name, $parameters, $locale, $absolute);
    }
}
