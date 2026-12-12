<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Supported Locales
    |--------------------------------------------------------------------------
    |
    | Every translated route is registered once per locale listed here, under
    | /{locale}/... and with the name "{name}.{locale}". The labels are what
    | the Inertia middleware shares.
    |
    */

    'supported_locales' => [
        'en' => [
            'name' => 'English',
            'native' => 'English',
        ],
        'tr' => [
            'name' => 'Turkish',
            'native' => 'Türkçe',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Locale
    |--------------------------------------------------------------------------
    |
    | The locale of hreflang's x-default and, when hide_default_locale is on,
    | the one served without a prefix (/about-us instead of /en/about-us).
    | null means config('app.locale').
    |
    */

    'default_locale' => null,

    'hide_default_locale' => true,

];
