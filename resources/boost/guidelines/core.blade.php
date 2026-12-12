@verbatim
## enesthedev/translated-routes

Localized route URIs for Laravel 12/13 (`/about-us`, `/tr/hakkimizda`) from lang files, with locale detection from the URL, `route()` that follows the current locale, hreflang tags, sitemaps and 301s for renamed URIs. Do not add mcamara/laravel-localization or codezero/laravel-localized-routes next to it.

- Translations live in `lang/{locale}/routes.php` (or one `lang/routes.php` keyed by locale). Key = the route URI as written in the route file, without group prefixes; value = the URI in that locale. Keep `{parameters}` in the value. `*` in a key matches exactly one segment.
- A value may be a list `['current', 'old', ...]`: old URIs 301-redirect to the current one (GET routes only, parameters and query string kept). Use this instead of hand-written redirects when a URI is renamed.
- Mark routes with `->translate()` or wrap them in `Route::translateGroup([...], fn () => ...)`. Inside a `translateGroup`, `->translate()` is redundant (a route is only ever localized once).
- Each route becomes one route per key of `config('translated-routes.supported_locales')`, named `{name}.{locale}` (`about.en`, `about.tr`). The default locale has no URL prefix while `hide_default_locale` is true. The plain name (`about`) no longer exists as a route.
- Generate URLs with `route('about')` (current locale) or `localized_route('about', $params, 'tr')` (a given locale). Do not build `/tr/...` strings by hand.
- The locale comes from the matched route (`App::setLocale` on `RouteMatched`). Do not add locale-detecting middleware for translated routes.
- Group prefixes (`Route::prefix('admin')`) are not translated; only the route's own URI is.
- Put `@hreflang` in the `<head>` of layouts for translated pages; use `TranslatedRoutes::alternates()` for a language switcher.
- Inertia: add the `share-inertia-locale` middleware to the web group; pages get `locale` (`current`, `alternates`) and a once prop `locales` (`default`, `supported`).
- After editing lang route files, run `php artisan translated-routes:validate`; with `route:cache` enabled, re-run `php artisan route:cache`.
@endverbatim
