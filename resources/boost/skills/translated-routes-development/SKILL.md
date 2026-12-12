---
name: translated-routes-development
description: "Use when working with enesthedev/translated-routes: localized or translated URLs in Laravel (/about-us vs /tr/hakkimizda), multilingual routes, lang/{locale}/routes.php files, ->translate() or Route::translateGroup(), localized_route(), route() in another locale, language switchers, hreflang tags, multilingual sitemaps, 301 redirects for renamed URIs, or sharing locale data with Inertia. Do not use for translating UI strings (use __() and lang files) or for packages like mcamara/laravel-localization."
license: MIT
metadata:
  author: enesthedev
---
# Translated Routes

Laravel 12/13, PHP 8.3+. No dependency beyond Laravel. Config: `config/translated-routes.php`.

## Setup

```bash
composer require enesthedev/translated-routes
php artisan vendor:publish --tag=translated-routes-config   # set supported_locales
php artisan translated-routes:install                       # writes lang/{locale}/routes.php examples
```

```php
// config/translated-routes.php
'supported_locales' => ['en' => ['name' => 'English', 'native' => 'English'], 'tr' => ['name' => 'Turkish', 'native' => 'Türkçe']],
'default_locale' => null,        // null = config('app.locale'); hreflang x-default and the unprefixed locale
'hide_default_locale' => true,   // default locale served without /{locale}
```

## Translations

```php
// lang/tr/routes.php — key: URI as written in the route file (no group prefix); value: URI in this locale
return [
    'about' => ['hakkimizda', 'hakkinda'],  // current first; /tr/hakkinda 301-redirects to /tr/hakkimizda
    'blog/{slug}' => 'gunluk/{slug}',       // keep parameters
    'docs/*' => 'belgeler/*',               // * = exactly one segment
];
```

Alternative: one `lang/routes.php` returning `['en' => [...], 'tr' => [...]]`. When it exists and is not empty, per-locale files are ignored. A key without a translation keeps its URI (still prefixed per locale).

## Routes

```php
Route::get('about', AboutController::class)->name('about')->translate();
Route::get('blog/{slug}', [PostController::class, 'show'])->name('blog.show')->translate();

Route::translateGroup(['middleware' => 'auth', 'prefix' => 'account', 'as' => 'account.'], function () {
    Route::get('settings', SettingsController::class)->name('settings');
});
```

Result for `en` (default) and `tr`: `GET /about-us` named `about.en`, `GET /tr/hakkimizda` named `about.tr`; `/account/settings` and `/tr/account/ayarlar`. The prefix `account` is not translated.

- In route files the order of `->translate()` and `->name()` does not matter (expansion waits for boot). Routes registered after boot (e.g. inside a test) expand immediately: call `->name()` before `->translate()`.
- Visiting a localized route sets `App::getLocale()` to its locale before route middleware and controllers run.

## URLs

```php
route('about');                              // current locale's variant (about.{locale})
localized_route('about', [], 'tr');          // https://app.test/tr/hakkimizda
localized_route('blog.show', ['slug' => 'x'], 'en', absolute: false);
TranslatedRoutes::alternates();              // ['en' => url, 'tr' => url] for the current route, [] if not translated
non_localized_url('/tr/about?x=1');          // '/about?x=1'
```

Facade: `Enes\TranslatedRoutes\Facades\TranslatedRoutes` (`translate`, `has`, `previous`, `locales`, `defaultLocale`, `getLocaleData`, `alternates`, `hreflang`, `localizedRoute`, `all`, `getSupportedLocales`, `flush`).

## SEO

- Blade layout `<head>`: `@hreflang` prints `<link rel="alternate" hreflang="...">` per locale plus `x-default`. Prints nothing on untranslated routes.
- Sitemap with hreflang alternates:

```php
use Enes\TranslatedRoutes\Sitemap;

$sitemap = Sitemap::make()->addTranslatedRoutes();   // every parameterless translated page

foreach (Post::all() as $post) {
    $sitemap->add('blog.show', ['slug' => $post->slug], $post->updated_at); // name without the locale suffix
}

$sitemap->writeTo(public_path('sitemap.xml'));
```

`add()` throws `InvalidArgumentException` for a name that is not a translated route. CLI: `php artisan translated-routes:sitemap [--output=public/sitemap.xml]` (parameterless pages only).

## Inertia

Add the `share-inertia-locale` middleware alias to the web group. Pages receive `locale`: `{ current, alternates: { [code]: url } }` (lazy) and `locales`: `{ default, supported: [{ code, name, native }] }` (a once prop: sent on the first visit only). Build the language switcher from `locales.supported` and `locale.alternates`; mark the active one with `code === locale.current`.

Wayfinder: localized routes are ordinary named routes; `about.tr` is exported as `tr` from `@/routes/about` (`import { en, tr } from '@/routes/about'`).

## Commands

- `translated-routes:install`: creates `lang/{locale}/routes.php` per supported locale (asks before overwriting).
- `translated-routes:validate`: values that are not a string or a list of strings, keys missing in a locale, translated routes without a translation, two keys with the same URI in a locale (errors, exit 1), unused keys (warnings). Run it after editing lang route files and in CI.
- `translated-routes:list [--locale=tr]`
- `translated-routes:sitemap [--output=...]`: parameterless translated GET routes, auth-only ones included; URLs use `APP_URL`.
- `translated-routes:export --format=json|js|ts [--output=...]` (default `public/translations/routes.{format}`; current URIs only)

## Gotchas

- `route:cache` works; translations are read when routes register, so re-run `route:cache` after changing lang route files.
- Do not hard-code `/tr/...` paths or add a locale `{locale}` route parameter; the package creates the prefixes.
- Previous-URI redirects exist only for GET routes.
- Home page: `Route::get('/', ...)->name('home')->translate()` serves `/` and `/tr` with no lang entry. For a browser-language redirect on `/`, set `hide_default_locale` to `false`, register `Route::get('home', ...)->name('home')->translate()` with `'home' => '/'` in every locale file, and redirect `/` to `localized_route('home', [], $request->getPreferredLanguage(TranslatedRoutes::locales()))`.
- The locale comes only from the URL; there is no session, domain or `Accept-Language` detection.
- The bare route name does not exist: use `request()->routeIs('about.*')` and `Route::has('about.en')`; `route('about')` still works.
- `Route::resource(...)->translate()` and `Route::middleware(...)->translate()` (no verb) do not exist; wrap them in `Route::translateGroup()`. A resource needs `'posts'`, `'posts/*'` (covers `create` and `{post}`) and `'posts/*/edit'` keys in every locale's file.
- Translated copies keep the original route's position: declare catch-alls (`{page}`) after translated routes as usual. Use `Route::fallback(...)->translate()` for localized 404s.
- Two keys translating to the same URI in a locale collide; `translated-routes:validate` reports it.
- Octane: add `'lang'` to `octane.watch` (or `octane:reload`) after editing route translations.
- Livewire full-page components translate like any route; update requests keep the locale and `alternates()` still returns the page's URLs.
- Folio pages cannot be translated (one fallback route); mount a directory per locale with a locale-setting middleware instead.
- `alternates()` drops the query string (right for hreflang). Append `request()->getQueryString()` for a language switcher if needed.
- Feature tests: request the real URLs (`$this->get('/tr/hakkimizda')`), and assert on names like `about.tr`.
