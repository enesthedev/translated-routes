<p align="center">
  <img src=".github/assets/logo.svg" alt="Translated Routes logo" width="160">
</p>

<h1 align="center">Translated Routes</h1>

<p align="center">
  Localized URLs for Laravel's own localization. Laravel 12 and 13, no other dependency.
</p>

<p align="center">
  <a href="https://packagist.org/packages/enesthedev/translated-routes"><img src="https://img.shields.io/packagist/v/enesthedev/translated-routes.svg?style=flat-square" alt="Latest Version on Packagist"></a>
  <a href="https://packagist.org/packages/enesthedev/translated-routes"><img src="https://img.shields.io/packagist/dt/enesthedev/translated-routes.svg?style=flat-square" alt="Total Downloads"></a>
</p>

<p align="center">
  <a href="#installation">Installation</a> ·
  <a href="#usage">Usage</a> ·
  <a href="#seo-hreflang-sitemap-and-renamed-urls">SEO</a> ·
  <a href="#frontend-inertia-wayfinder-ziggy">Frontend</a> ·
  <a href="#artisan-commands">Commands</a> ·
  <a href="#upgrading-from-3x">Upgrading</a>
</p>

Laravel already translates your text with `__()` and `lang/` files. This package adds the missing part: the URLs. Mark a route with `->translate()` and it is served in every locale, `/about-us` in English and `/tr/hakkimizda` in Turkish. The URL sets the locale, `route()` links to the current locale, and the hreflang tags and sitemap that search engines need come built in.

```php
Route::get('about', AboutController::class)->name('about')->translate();
```

| URL | Locale | Route name |
|---|---|---|
| `/about-us` | `en` (default, no prefix) | `about.en` |
| `/tr/hakkimizda` | `tr` | `about.tr` |

## When to use it

Use it when:

- the same page needs a different URL per language (`/about-us`, `/tr/hakkimizda`);
- the locale should come from the URL, with the default language optionally unprefixed;
- you want hreflang tags, a multilingual sitemap and 301s for renamed URLs without extra packages;
- you want to stay on Laravel's own localization (`__()`, `lang/`) and keep `route()` and `route:cache`.

Look elsewhere when:

- every language shares the same URLs and only the UI text changes: Laravel's `__()` is enough;
- the locale comes from a domain or subdomain, the session or `Accept-Language` rather than a path prefix;
- slugs are stored per locale in the database: use a translatable model package for the slugs, and this package for the fixed route segments;
- you are on Laravel 11 or PHP 8.2: use 3.x.

## Features

- One route per locale from a single definition, with `->translate()` or `Route::translateGroup()`.
- The locale comes from the URL: `/tr/...` runs your controller with `App::getLocale() === 'tr'`.
- `route('about')` links to the current locale's URL. `localized_route('about', [], 'en')` links to any locale.
- `@hreflang` Blade directive with `x-default`.
- XML sitemap with hreflang alternates, from a command or a small builder.
- Renamed a URL? Keep the old one in the lang file and it 301-redirects to the new one, query string included.
- Wildcards: `'docs/*' => 'belgeler/*'`.
- Works with `route:cache`: every route is registered up front, so nothing depends on the locale at registration time.
- Inertia middleware with the locale list and the current page's URLs in each locale.
- Commands to scaffold, validate, list and export translations.

It does not translate page content (use `__()`), and it does not guess the visitor's language on `/` (see [The home page](#the-home-page)).

## Requirements

| Dependency | Version |
|---|---|
| PHP | 8.3+ |
| Laravel | 12.x or 13.x |

## Installation

```bash
composer require enesthedev/translated-routes
php artisan vendor:publish --tag="translated-routes-config"
php artisan translated-routes:install
```

`install` creates `lang/{locale}/routes.php` for every locale in the config. The service provider and the `TranslatedRoutes` facade are auto-discovered.

Using [Laravel Boost](https://github.com/laravel/boost)? Run `php artisan boost:install` (or `boost:update`) and select `enesthedev/translated-routes` to give your agent the package's guideline and skill.

<details>
<summary>Install with an AI agent</summary>

```text
Add enesthedev/translated-routes to this Laravel app for localized URLs.

1. composer require enesthedev/translated-routes
2. php artisan vendor:publish --tag=translated-routes-config, then set supported_locales
   in config/translated-routes.php to this app's languages (the default locale is app.locale).
3. php artisan translated-routes:install, then edit lang/{locale}/routes.php: key = the route
   URI as written in routes/web.php (no group prefix), value = the URI in that locale.
   Keep {parameters}. Use ['new', 'old'] to 301-redirect an old URI.
4. Add ->translate() to the public GET routes that need localized URLs (or wrap them in
   Route::translateGroup([...], fn () => ...)). Keep the existing ->name() calls.
5. Replace hand-built locale URLs with route('name') or localized_route('name', $params, $locale).
   Remove any locale-prefix middleware or {locale} route parameter that did the same job.
6. Add @hreflang to the <head> of the main Blade layout. If the app uses Inertia, add the
   share-inertia-locale middleware to the web group and build the language switcher from
   the locale.alternates prop.
7. Run php artisan translated-routes:validate and php artisan translated-routes:list,
   then run the test suite.

Read README.md and resources/boost/skills/translated-routes-development/SKILL.md in
vendor/enesthedev/translated-routes before you start.
```

</details>

## Usage

### 1. Configure the locales

`config/translated-routes.php`:

```php
return [
    'supported_locales' => [
        'en' => ['name' => 'English', 'native' => 'English'],
        'tr' => ['name' => 'Turkish', 'native' => 'Türkçe'],
    ],

    'default_locale' => null,       // null: config('app.locale')
    'hide_default_locale' => true,  // /about-us instead of /en/about-us
];
```

The default locale is the one without a prefix. With `app.locale` set to `en` you get `/about-us` and `/tr/hakkimizda`; set it (or `default_locale`) to `tr` and you get `/hakkimizda` and `/en/about-us`. It is read once at boot, so changing the locale per request does not move the prefix.

### 2. Write the translations

A key is the route URI as you write it in the route definition, with its parameters and **without group prefixes**. A value is the URI in that locale.

`lang/en/routes.php`

```php
return [
    'about' => 'about-us',
    'products/{category}/{id}' => 'products/{category}/{id}',
];
```

`lang/tr/routes.php`

```php
return [
    'about' => 'hakkimizda',
    'products/{category}/{id}' => 'urunler/{category}/{id}',
];
```

Or keep every locale in one `lang/routes.php` (then the per-locale files are ignored):

```php
return [
    'en' => ['about' => 'about-us'],
    'tr' => ['about' => 'hakkimizda'],
];
```

A key with no translation keeps its own URI, still once per locale: `/contact` and `/tr/contact`.

### 3. Mark the routes

```php
use Illuminate\Support\Facades\Route;

Route::get('about', [PageController::class, 'about'])->name('about')->translate();

Route::get('products/{category}/{id}', [ProductController::class, 'show'])
    ->name('products.show')
    ->translate();

// Every route the closure registers is localized. The usual group attributes work.
Route::translateGroup(['prefix' => 'account', 'middleware' => 'auth', 'as' => 'account.'], function () {
    Route::get('settings', [SettingsController::class, 'edit'])->name('settings');
});
```

That registers:

| URI | Name |
|---|---|
| `/about-us`, `/tr/hakkimizda` | `about.en`, `about.tr` |
| `/products/{category}/{id}`, `/tr/urunler/{category}/{id}` | `products.show.en`, `products.show.tr` |
| `/account/settings`, `/tr/account/ayarlar` | `account.settings.en`, `account.settings.tr` |

Group prefixes are kept as written and come after the locale prefix. In route files, methods after `->translate()` (`->name()`, `->middleware()`, `->where()`) still apply to every locale, because the copies are made once all route files are loaded. Routes registered after the app has booted (in a test, say) are copied right away, so call `->translate()` last there.

The copies keep the original route's place, so declaration order works as usual: a catch-all like `Route::get('{page}', ...)` declared after your translated routes does not swallow them. With the default locale unprefixed, a translated route that starts with a parameter (`{category}/{slug}`) never takes `/tr/...` for itself: its first parameter skips the other locale codes. `Route::fallback(...)->translate()` gives each locale its own fallback, so a 404 under `/tr/` renders in Turkish.

`Route::middleware(...)->translate()` and `Route::resource(...)->translate()` are not available: Laravel's route registrar and pending resource do not accept macros. Use `translateGroup()`, with a wildcard key covering the resource's URIs if you like (`'photos/*' => 'fotograflar/*'`, plus `'photos'` and `'photos/*/edit'`).

#### Route names

Each locale has its own name, and the bare name no longer exists as a route:

```php
request()->routeIs('about.*');     // true on /about-us and /tr/hakkimizda; routeIs('about') is false
Route::currentRouteName();         // 'about.tr'
Route::has('about.en');            // Route::has('about') is false
```

Starter-kit checks like `@if (Route::has('login'))` need the suffixed name once `login` is translated.

### 4. Link to the routes

```php
route('about');                                  // current locale: /about-us or /tr/hakkimizda
route('about.tr');                               // always Turkish
localized_route('about', [], 'tr');              // the same, by locale code
localized_route('products.show', ['phones', 42], 'tr'); // /tr/urunler/phones/42
```

`route('about')` works because the package teaches Laravel's URL generator to try `about.{current locale}` when `about` itself does not exist. Another package that also sets `URL::resolveMissingNamedRoutesUsing()` would replace this; use the suffixed names in that case.

### The locale comes from the URL

When a request matches a localized route, the package calls `App::setLocale()` before any route middleware or controller runs. `__()`, validation messages, `Carbon` dates, everything Laravel localizes follows. Routes you did not translate leave the locale alone, so they run in `app.locale`: an API call from a `/tr` page, or a 404 under `/tr/` with no translated fallback (see above), is not Turkish unless you set the locale yourself.

### The home page

`/` is yours. Either translate it like any route (key `/`: `/` and `/tr`), or redirect to the visitor's language:

```php
Route::get('/', fn (Request $request) => redirect(localized_route(
    'home', [], $request->getPreferredLanguage(TranslatedRoutes::locales()) ?? TranslatedRoutes::defaultLocale()
)));
```

### Wildcards

A `*` in a key matches exactly one path segment. Each `*` in the value is replaced, in order, with the segment it matched:

```php
return [
    'user/*/profile' => 'kullanici/*/profil',  // user/{id}/profile -> kullanici/{id}/profil
    'docs/*' => 'belgeler/*',                  // docs/{page} -> belgeler/{page}, not docs/{a}/{b}
];
```

Exact keys win over wildcards. Among wildcards, the first match in the file wins. Other characters in a key are literal.

## SEO: hreflang, sitemap and renamed URLs

### hreflang tags

Put `@hreflang` in your layout's `<head>`:

```blade
<head>
    @hreflang
</head>
```

On `/tr/hakkimizda` it renders:

```html
<link rel="alternate" hreflang="en" href="https://example.com/about-us">
<link rel="alternate" hreflang="tr" href="https://example.com/tr/hakkimizda">
<link rel="alternate" hreflang="x-default" href="https://example.com/about-us">
```

It uses the current route's parameters, so `/tr/gunluk/hello` gets `/blog/hello` as its English alternate. On a page that is not translated it renders nothing. `TranslatedRoutes::alternates()` returns the same URLs as an array.

### Sitemap

hreflang in the HTML is enough for search engines; a sitemap is not required for it. A sitemap still helps them find pages, and it can carry the same alternates. For the pages without parameters, one command does it:

```bash
php artisan translated-routes:sitemap   # writes public/sitemap.xml
```

Pages with parameters (posts, products) come from your data, so add them in your own command or scheduled job:

```php
use Enes\TranslatedRoutes\Sitemap;

Sitemap::make()
    ->addTranslatedRoutes()                       // every parameterless translated page
    ->add('blog.show', ['slug' => $post->slug], $post->updated_at)
    ->writeTo(public_path('sitemap.xml'));
```

`add()` takes the route name without the locale suffix. Every page is written once per locale, each entry listing all its alternates and `x-default`, the format Google documents for hreflang in sitemaps. For more than 50,000 URLs, split the pages over several `Sitemap` instances and files.

### Renamed URLs

Change a translation and the old URL would 404, losing its search ranking and links. Keep the old URI after the new one instead:

```php
// lang/tr/routes.php
return [
    'about' => ['hakkimizda', 'hakkinda'],        // /tr/hakkinda -> 301 -> /tr/hakkimizda
    'blog/{slug}' => ['gunluk/{slug}', 'yazilar/{slug}'],
];
```

The first item is the current URI, the rest are previous ones. Parameters and the query string carry over (`/tr/yazilar/hello?page=2` redirects to `/tr/gunluk/hello?page=2`). Redirects are added for GET routes and exact keys, not wildcards.

## Frontend: Inertia, Wayfinder, Ziggy

### Inertia

The `share-inertia-locale` middleware shares two props when `inertiajs/inertia-laravel` is installed:

```php
Route::middleware(['web', 'share-inertia-locale'])->group(function () {
    Route::get('about', [PageController::class, 'about'])->name('about')->translate();
});
```

```typescript
export interface PageProps {
  locale: {
    current: string;
    alternates: Record<string, string>; // the current page in every locale
  };
  locales: {
    default: string;
    supported: { code: string; name: string; native: string }[];
  };
}
```

`locale` is lazy, so a partial reload that does not ask for it skips it. `locales` is the same on every page: on Inertia versions with once props it is sent on the first visit only and the client keeps it across navigations.

`alternates` makes a language switcher a few lines:

```tsx
import { Link, usePage } from '@inertiajs/react';

export default function LanguageSwitcher() {
  const { locale, locales } = usePage<PageProps>().props;

  return (
    <nav className="flex gap-2">
      {locales.supported.map((lang) => (
        <Link key={lang.code} href={locale.alternates[lang.code] ?? '/'} className={lang.code === locale.current ? 'font-bold' : ''}>
          {lang.native}
        </Link>
      ))}
    </nav>
  );
}
```

### Wayfinder and Ziggy

The localized routes are ordinary named routes, so route generators pick them up with no extra setup. With [Laravel Wayfinder](https://github.com/laravel/wayfinder), import them by name: `about.tr` becomes `tr` in `@/routes/about`:

```typescript
import { en, tr } from '@/routes/about';

tr.url(); // '/tr/hakkimizda'
```

Prefer the named imports: when one controller method serves several routes, Wayfinder's controller import becomes an object keyed by URI.

With Ziggy: `route(`about.${locale.current}`)`.

### Exporting the translations

For a frontend that needs the raw translations rather than routes:

```bash
php artisan translated-routes:export --format=ts --output=resources/js/translations/routes.ts
```

JSON, JS and TypeScript are supported. The TypeScript file exports `RouteKey` and `Locale` types and a `getRoute(key, locale)` function. `locale` defaults to `app.locale` at export time, so pass the page's locale (for example the Inertia `locale.current` prop) to get the visitor's language. The output has no timestamp, so it can be committed.

## Octane, Livewire, Folio

- **Octane:** works as is; the locale is set per request from the URL and Octane resets it afterwards. Localized URIs are built when a worker boots, so add `'lang'` to `watch` in `config/octane.php` (or run `octane:reload`) after editing route translations, and re-run `route:cache` if you cache routes.
- **Livewire:** full-page components can be translated like any route (`Route::livewire('counter', Counter::class)->name('counter')->translate()`, or `Route::get(...)`). Livewire keeps the locale on update requests, and `alternates()`, `@hreflang` and the Inertia props use the page's route there, not Livewire's update route.
- **Folio:** Folio pages are served by one fallback route, so they cannot be translated. `route()` keeps working for Folio's named pages. For localized Folio pages, mount one directory per locale (`Folio::path(resource_path('views/pages/tr'))->uri('/tr')`) with a middleware that sets the locale; hreflang is not generated for them.

## Artisan commands

| Command | What it does |
|---|---|
| `translated-routes:install` | Creates `lang/{locale}/routes.php` for every supported locale, asking before it overwrites a file. |
| `translated-routes:validate` | Fails on keys missing in a locale, invalid values, and translated routes with no translation in a locale. Warns about keys no route uses. Exits non-zero, so it fits in CI. |
| `translated-routes:list [--locale=tr]` | Lists the localized routes: method, locale, key, URI and name. |
| `translated-routes:export [--format=json\|js\|ts] [--output=path]` | Exports the translations for a frontend. |
| `translated-routes:sitemap [--output=path]` | Writes a sitemap of the parameterless translated pages. |

## Facade and helpers

```php
use Enes\TranslatedRoutes\Facades\TranslatedRoutes;

TranslatedRoutes::translate('about', 'tr');   // 'hakkimizda'
TranslatedRoutes::has('about', 'tr');         // true
TranslatedRoutes::previous('about', 'tr');    // ['hakkinda']
TranslatedRoutes::alternates();               // current page in every locale
TranslatedRoutes::hreflang();                 // the tags @hreflang prints
TranslatedRoutes::locales();                  // ['en', 'tr']
TranslatedRoutes::defaultLocale();            // 'en'
TranslatedRoutes::getLocaleData();            // what the Inertia middleware shares
TranslatedRoutes::all();                      // the lang files, per locale

localized_route('about', [], 'tr');
non_localized_url('/tr/about?page=2');        // '/about?page=2'
```

## Upgrading from 3.x

Version 4 changes the model: instead of translating each route into the locale that was active while the routes loaded, it registers every route in every locale. You no longer need a locale package to set the locale before the routes load.

- **Requirements:** PHP 8.3+, Laravel 12 or 13.
- **Route names get a locale suffix.** `about` becomes `about.en` and `about.tr`. `route('about')` keeps working and returns the current locale's URL.
- **URLs get a locale prefix**, except the default locale when `hide_default_locale` is on. If you used mcamara/laravel-localization only for translated URLs, remove its `prefix => LaravelLocalization::setLocale()` group around these routes.
- **The URL sets the locale.** Remove middleware that set it from the session for these routes.
- **Keys no longer include group prefixes.** Change keys like `'admin/about'` to `'about'`.
- **`*` matches one segment.** Add `'docs/*/*'` if you relied on `'docs/*'` matching deeper paths.
- **Removed:** the cache layer (`cache_enabled`, `cache_ttl`, `clearCache()`, `translated-routes:clear`) and `translated-routes:profile`. Translation files are read once per process.
- **`non_localized_url()`** removes only a leading locale segment.
- **`routeIs('about')` and `Route::has('about')` are false**; use `routeIs('about.*')` and `Route::has('about.en')`.

## Development

```bash
composer install
composer test       # Pest
composer analyse    # PHPStan (Larastan, level 8)
composer format     # Laravel Pint
```

GitHub Actions run the tests on PHP 8.3, 8.4 and 8.5 against Laravel 12 and 13, plus PHPStan, on every pull request.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

MIT. See [LICENSE.md](LICENSE.md).
