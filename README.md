<p align="center">
  <img src="https://raw.githubusercontent.com/enesthedev/translated-routes/main/.github/assets/logo.svg" alt="Translated Routes logo" width="160">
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
  <a href="#quick-start">Quick start</a> ·
  <a href="#guides">Guides</a> ·
  <a href="#seo">SEO</a> ·
  <a href="#frontend">Frontend</a> ·
  <a href="#reference">Reference</a> ·
  <a href="#octane-livewire-folio-compatibility">Octane, Livewire, Folio</a> ·
  <a href="#upgrading-from-3x">Upgrading</a>
</p>

Laravel translates your text with `__()` and `lang/` files. This package translates the URLs. Mark a route with `->translate()` and it is served in every locale. The URL sets the locale, `route()` links to the current locale, and hreflang tags, a sitemap and 301s for renamed URLs are built in.

```php
Route::get('about', AboutController::class)->name('about')->translate();
```

| URL | Locale | Route name |
|---|---|---|
| `/about-us` | `en` (default, no prefix) | `about.en` |
| `/tr/hakkimizda` | `tr` | `about.tr` |

The locale comes only from the URL path: there is no session, domain or browser-language detection. To send visitors on `/` to their browser's language, see [The home page](#the-home-page).

## Quick start

Requires PHP 8.3+ and Laravel 12 or 13. On Laravel 11, use 3.x.

**1. Install and publish the config.**

```bash
composer require enesthedev/translated-routes
php artisan vendor:publish --tag="translated-routes-config"
```

**2. List your locales** in `config/translated-routes.php`. The default locale (`app.locale` unless you set `default_locale`) has no URL prefix.

```php
'supported_locales' => [
    'en' => ['name' => 'English', 'native' => 'English'],
    'tr' => ['name' => 'Turkish', 'native' => 'Türkçe'],
],
```

**3. Translate the URIs.** `php artisan translated-routes:install` creates `lang/{locale}/routes.php` for each locale, pre-filled with the examples below; replace them with your own routes. The key is the route URI as written in your route file, and the value is the URI in that locale:

```php
// lang/en/routes.php
return [
    'about' => 'about-us',
    'contact' => 'contact',
    'blog/{slug}' => 'blog/{slug}',
];

// lang/tr/routes.php
return [
    'about' => 'hakkimizda',
    'contact' => 'iletisim',
    'blog/{slug}' => 'gunluk/{slug}',
];
```

**4. Mark the routes.**

```php
// routes/web.php
Route::get('about', [PageController::class, 'about'])->name('about')->translate();
Route::get('contact', [PageController::class, 'contact'])->name('contact')->translate();
Route::get('blog/{slug}', [PostController::class, 'show'])->name('blog.show')->translate();
```

**5. Link to them** with the name you already use. `route()` returns the current locale's URL:

```php
// Absolute URLs, shown here without the host.
route('about');                            // /about-us, or /tr/hakkimizda on a Turkish page
route('blog.show', 'hello');               // /blog/hello or /tr/gunluk/hello
localized_route('about', [], 'tr');        // /tr/hakkimizda on any page
```

**Check it:** `php artisan translated-routes:list` shows every localized route, and `php artisan translated-routes:validate` reports missing translations. Open `/tr/hakkimizda`: your controller runs with `App::getLocale() === 'tr'`, so `__()`, validation messages and dates are Turkish.

If you cache routes, re-run `php artisan route:cache` after you edit a `routes.php` lang file.

Using [Laravel Boost](https://github.com/laravel/boost)? Run `php artisan boost:install` (or `boost:update`) and select `enesthedev/translated-routes` to give your AI agent this package's guideline and skill.

## Guides

### Translation files

- A key is the URI **without group prefixes**, with its `{parameters}`. Keep the parameters in the value.
- A key missing from a locale's file keeps its own URI there (`/tr/contact`), and `translated-routes:validate` reports it.
- You can keep every locale in one `lang/routes.php` instead. Then the per-locale files are ignored:

```php
return [
    'en' => ['about' => 'about-us'],
    'tr' => ['about' => 'hakkimizda'],
];
```

### Which locale is unprefixed

The default locale is served without a prefix. With `app.locale` set to `en` you get `/about-us` and `/tr/hakkimizda`. Set it (or `default_locale`) to `tr` and you get `/hakkimizda` and `/en/about-us`. Set `hide_default_locale` to `false` to prefix every locale: `/en/about-us`. The default is read once at boot, so `App::setLocale()` during a request does not move it.

### Groups

`Route::translateGroup()` localizes every route its closure registers. It takes the usual group attributes. Prefixes are kept as written and are never translated:

```php
Route::translateGroup(['prefix' => 'account', 'middleware' => 'auth', 'as' => 'account.'], function () {
    Route::get('settings', [SettingsController::class, 'edit'])->name('settings');
});
// lang/tr/routes.php: 'settings' => 'ayarlar'
// /account/settings and /tr/account/ayarlar, named account.settings.en and account.settings.tr
```

Use a group for resources too: `Route::resource(...)->translate()` and `Route::middleware(...)->translate()` (without a verb such as `get`) do not exist. A resource needs these keys, where `posts/*` also covers `posts/create` and `posts/{post}`:

```php
Route::translateGroup([], fn () => Route::resource('posts', PostController::class));
// lang/tr/routes.php: 'posts' => 'yazilar', 'posts/*' => 'yazilar/*', 'posts/*/edit' => 'yazilar/*/duzenle'
```

The other locales' files need the same keys, even untranslated (`'posts' => 'posts'`, and so on), or `validate` reports them missing.

### Route names

Each locale has its own route name. The bare name is not a route:

```php
request()->routeIs('about.*');     // true on /about-us and /tr/hakkimizda; routeIs('about') is false
Route::currentRouteName();         // 'about.tr'
Route::has('about.en');            // Route::has('about') is false
```

`route('about')` still works: when `about` does not exist, the package tries `about.{current locale}`. Starter-kit checks like `@if (Route::has('login'))` need the suffixed name once `login` is translated.

### Language switcher

`TranslatedRoutes::alternates()` returns the current page's URL in every locale, with the current parameters:

```blade
<nav>
    @foreach (TranslatedRoutes::alternates() as $code => $url)
        <a href="{{ $url }}" @if ($code === app()->getLocale()) aria-current="page" @endif>{{ strtoupper($code) }}</a>
    @endforeach
</nav>
```

On a page that is not translated it returns an empty array. The query string is not carried over; append `request()->getQueryString()` if the switcher should keep it. For Inertia, see [Inertia](#inertia).

### The home page

To serve `/` and `/tr`, translate it like any route. No lang entry is needed:

```php
Route::get('/', HomeController::class)->name('home')->translate();
```

To send visitors on `/` to their browser's language instead, prefix every locale (`'hide_default_locale' => false`) and give the home page its own key, translated to `/` in every locale (`'home' => '/'` in each `routes.php`). The home pages are then `/en` and `/tr`, and `/` is free for the redirect:

```php
use Enes\TranslatedRoutes\Facades\TranslatedRoutes;
use Illuminate\Http\Request;

Route::get('home', HomeController::class)->name('home')->translate();

// A browser language you do not support gets the first locale in supported_locales.
Route::get('/', fn (Request $request) => redirect(
    localized_route('home', [], $request->getPreferredLanguage(TranslatedRoutes::locales()))
));
```

### Wildcards

A `*` in a key matches exactly one path segment. Each `*` in the value is replaced, in order, with the segment it matched:

```php
return [
    'user/*/profile' => 'kullanici/*/profil',  // user/{id}/profile -> kullanici/{id}/profil
    'docs/*' => 'belgeler/*',                  // docs/{page}, not docs/{a}/{b}
];
```

Exact keys win over wildcards. Among wildcards, the first match in the file wins.

## SEO

### hreflang tags

Put `@hreflang` in your layout's `<head>`. On `/tr/gunluk/hello` it renders:

```html
<link rel="alternate" hreflang="en" href="https://example.com/blog/hello">
<link rel="alternate" hreflang="tr" href="https://example.com/tr/gunluk/hello">
<link rel="alternate" hreflang="x-default" href="https://example.com/blog/hello">
```

On a page that is not translated it renders nothing.

### Sitemap

For the translated pages without parameters, one command writes `public/sitemap.xml`:

```bash
php artisan translated-routes:sitemap
```

It lists every parameterless translated GET route, including ones behind `auth`. URLs use `APP_URL`, since the command runs in the console. If some translated pages are private, skip `addTranslatedRoutes()` and `add()` the public ones yourself.

Pages with parameters come from your data, so add them in your own command or scheduled job. `add()` takes the route name without the locale suffix:

```php
use Enes\TranslatedRoutes\Sitemap;

$sitemap = Sitemap::make()->addTranslatedRoutes();   // every parameterless translated page

foreach (Post::all() as $post) {
    $sitemap->add('blog.show', ['slug' => $post->slug], $post->updated_at); // name without the locale suffix
}

$sitemap->writeTo(public_path('sitemap.xml'));
```

Every page is written once per locale, listing all its alternates and `x-default`, as Google documents for hreflang in sitemaps. A sitemap file holds at most 50,000 URLs, so split larger sets over several `Sitemap` instances.

### Renamed URLs

Changing a translation would make the old URL 404. List the old URI after the new one to 301-redirect it:

```php
// lang/tr/routes.php
return [
    'about' => ['hakkimizda', 'hakkinda'],               // /tr/hakkinda -> 301 -> /tr/hakkimizda
    'blog/{slug}' => ['gunluk/{slug}', 'yazilar/{slug}'],
];
```

The first item is the current URI, the rest are previous ones. Parameters and the query string carry over: `/tr/yazilar/hello?page=2` redirects to `/tr/gunluk/hello?page=2`. Redirects are added for GET routes with exact keys, not wildcards.

## Frontend

### Inertia

With `inertiajs/inertia-laravel` installed, add the `share-inertia-locale` middleware to the `web` group in `bootstrap/app.php`:

```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: ['share-inertia-locale']);
})
```

It shares two props:

```typescript
export type PageProps = {
  locale: {
    current: string;
    alternates: Record<string, string>; // the current page in every locale
  };
  locales: {
    default: string;
    supported: { code: string; name: string; native: string }[];
  };
};
```

`locale` is lazy, so a partial reload that does not ask for it skips it. `locales` is the same on every page; on Inertia versions with once props, it is sent on the first visit only. A language switcher:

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

The localized routes are ordinary named routes, so route generators pick them up. With [Laravel Wayfinder](https://github.com/laravel/wayfinder), `about.tr` becomes `tr` in `@/routes/about`:

```typescript
import { en, tr } from '@/routes/about';

tr.url(); // '/tr/hakkimizda'
```

Prefer these named imports: when one controller method serves several routes, Wayfinder's controller import becomes an object keyed by URI. With Ziggy:

```typescript
route(`about.${locale.current}`);
```

### Exporting the translations

For a frontend that needs the raw translations rather than routes:

```bash
php artisan translated-routes:export --format=ts --output=resources/js/translations/routes.ts
```

JSON (the default), JS and TypeScript are supported; the default path is `public/translations/routes.{format}`. The TypeScript file exports `RouteKey` and `Locale` types and `getRoute(key, locale)`. `locale` defaults to `app.locale` at export time, so pass the page's locale (for example `locale.current`). The file has no timestamp, so it can be committed.

## Reference

### Configuration

| Key | Default | Meaning |
|---|---|---|
| `supported_locales` | `en`, `tr` | Locale code => `name` and `native` (used by the Inertia props). |
| `default_locale` | `null` | The unprefixed locale and hreflang's `x-default`. `null` means `app.locale`. |
| `hide_default_locale` | `true` | `false` prefixes every locale, including the default. |

### Artisan commands

| Command | What it does |
|---|---|
| `translated-routes:install` | Creates `lang/{locale}/routes.php` for every supported locale, asking before it overwrites a file. |
| `translated-routes:validate` | Errors: keys missing in a locale, invalid values, translated routes with no translation, and two keys with the same URI in a locale. Warnings: keys no route uses. Exits non-zero on errors, so it fits in CI. |
| `translated-routes:list [--locale=tr]` | Lists the localized routes: method, locale, key, URI and name. |
| `translated-routes:export [--format=json\|js\|ts] [--output=path]` | Exports the translations for a frontend. |
| `translated-routes:sitemap [--output=path]` | Writes a sitemap of the parameterless translated pages. |

### Facade and helpers

```php
use Enes\TranslatedRoutes\Facades\TranslatedRoutes;

TranslatedRoutes::translate('about', 'tr');          // 'hakkimizda'
TranslatedRoutes::has('about', 'tr');                // true
TranslatedRoutes::previous('about', 'tr');           // ['hakkinda']
TranslatedRoutes::localizedRoute('about', [], 'tr'); // same as localized_route()
TranslatedRoutes::alternates(absolute: false);       // current page in every locale: ['en' => '/about-us', 'tr' => '/tr/hakkimizda']
TranslatedRoutes::hreflang();                        // the tags @hreflang prints
TranslatedRoutes::locales();                         // ['en', 'tr']
TranslatedRoutes::defaultLocale();                   // 'en'
TranslatedRoutes::getLocaleData();                   // current, default, alternates, and supported keyed by code with an `active` flag
TranslatedRoutes::getSupportedLocales();             // the supported_locales config
TranslatedRoutes::flush();                           // clear the translation lookups held in memory (tests, long-running workers)
TranslatedRoutes::all();                             // the lang files, per locale

localized_route('about', [], 'tr', absolute: false); // '/tr/hakkimizda'
non_localized_url('/tr/about?page=2');               // '/about?page=2'
```

### Octane, Livewire, Folio compatibility

- **Octane:** works as is. Localized URIs are built when a worker boots, so add `'lang'` to `watch` in `config/octane.php` (or run `octane:reload`) after editing route translations.
- **Livewire:** translate full-page components like any route (`Route::livewire('counter', Counter::class)->name('counter')->translate()`). Update requests keep the locale, and `alternates()`, `@hreflang` and the Inertia props use the page's route.
- **Folio:** Folio pages are served by one fallback route, so they cannot be translated, but `route()` keeps working for Folio's named pages. For localized Folio pages, mount one directory per locale (`Folio::path(resource_path('views/pages/tr'))->uri('/tr')`) with a middleware that sets the locale. hreflang is not generated for them.

### Details and limits

- **Locale:** a localized route calls `App::setLocale()` before route middleware and controllers run. Routes you did not translate (an API call from a `/tr` page, an untranslated 404) run in `app.locale`.
- **Fallback:** `Route::fallback(...)->translate()` gives each locale its own fallback, so a 404 under `/tr/` renders in Turkish.
- **Order:** the localized copies keep the original route's place, so a catch-all like `Route::get('{page}', ...)` declared later does not swallow them.
- **Leading parameters:** with the default locale unprefixed, a translated route that starts with a parameter (`{category}/{slug}`) does not swallow other locales' URLs: `/tr/...` still reaches the Turkish routes.
- **Chaining in route files:** `->name()`, `->middleware()` and `->where()` after `->translate()` apply to every locale, because routes are copied once all route files have loaded. Routes registered after boot (in a test, say) are copied right away, so call `->translate()` last there.
- **`route()` fallback:** the package chains `URL::resolveMissingNamedRoutesUsing()` callbacks (Folio's, for example) instead of replacing them, whether they are registered before or after it. Localized names are tried first, then the other callback. Laravel keeps only one callback, so if several packages register one after this package, only the last of those is kept.
- **Not covered:** this package does not translate page content (use `__()`) or store slugs in the database. For per-locale database slugs, use a translatable model package for the slugs and this one for the fixed segments.

## Upgrading from 3.x

Version 4 registers every route in every locale, instead of translating each route into the locale that was active while the routes loaded. You no longer need a package to set the locale before the routes load.

- **Requirements:** PHP 8.3+, Laravel 12 or 13.
- **Route names get a locale suffix.** `about` becomes `about.en` and `about.tr`. `route('about')` keeps working and returns the current locale's URL.
- **`routeIs('about')` and `Route::has('about')` are false.** Use `routeIs('about.*')` and `Route::has('about.en')`.
- **URLs get a locale prefix**, except the default locale when `hide_default_locale` is on. If you used mcamara/laravel-localization only for translated URLs, remove its `prefix => LaravelLocalization::setLocale()` group around these routes.
- **The URL sets the locale.** Remove middleware that set it from the session for these routes.
- **Keys no longer include group prefixes.** Change keys like `'admin/about'` to `'about'`.
- **`*` matches one segment.** Add `'docs/*/*'` if you relied on `'docs/*'` matching deeper paths.
- **`non_localized_url()`** removes only a leading locale segment.
- **Removed:** the cache layer (`cache_enabled`, `cache_ttl`, `clearCache()`, `translated-routes:clear`) and `translated-routes:profile`. Translation files are read once per process.

## Development

```bash
composer install
composer test       # Pest
composer analyse    # PHPStan (Larastan, level 8)
composer format     # Laravel Pint
```

GitHub Actions run the tests on PHP 8.3, 8.4 and 8.5 against Laravel 12 and 13, plus PHPStan, on every pull request. See [CHANGELOG.md](CHANGELOG.md) for changes. MIT license, see [LICENSE.md](LICENSE.md).
