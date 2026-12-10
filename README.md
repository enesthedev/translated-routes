<p align="center">
  <img src=".github/assets/logo.svg" alt="Translated Routes logo" width="160">
</p>

<h1 align="center">Translated Routes</h1>

<p align="center">
  Simple, elegant route translation for Laravel 11+.
</p>

<p align="center">
  <a href="https://packagist.org/packages/enesthedev/translated-routes"><img src="https://img.shields.io/packagist/v/enesthedev/translated-routes.svg?style=flat-square" alt="Latest Version on Packagist"></a>
  <a href="https://packagist.org/packages/enesthedev/translated-routes"><img src="https://img.shields.io/packagist/dt/enesthedev/translated-routes.svg?style=flat-square" alt="Total Downloads"></a>
</p>

<p align="center">
  <a href="#installation">Installation</a> ·
  <a href="#usage">Usage</a> ·
  <a href="#configuration">Configuration</a> ·
  <a href="#inertiajs">Inertia.js</a> ·
  <a href="#artisan-commands">Commands</a> ·
  <a href="#development">Development</a>
</p>

Add `->translate()` to a route and its URI is replaced with the translation for the current locale. `/about` becomes `/about-us` in English and `/hakkimizda` in Turkish. Translations live in plain PHP files under `lang/`, and the package reads the locale from `App::getLocale()`, so it works with any locale management you already use.

## Features

- `->translate()` macro for single routes and `Route::translateGroup()` for groups.
- One file per locale (`lang/{locale}/routes.php`) or one file for all locales (`lang/routes.php`).
- Wildcard patterns such as `user/*/profile`, with the matched segments carried into the translation.
- Falls back to the original URI when no translation exists.
- Translations cached in memory and in Laravel's cache, with a configurable TTL.
- `share-inertia-locale` middleware that shares the current and supported locales with Inertia.js.
- Artisan commands to scaffold, validate, list, export (JSON, JS, TypeScript), profile and clear translations.
- `non_localized_url()` helper that strips locale segments from a URL.

What it does not do: locale detection or switching, session handling, redirects, or content translation. Use Laravel's `trans()` or a locale package for those.

## Requirements

| Dependency | Version |
|---|---|
| PHP | 8.2+ (CI runs 8.3 and 8.4) |
| Laravel | 11.x or 12.x |

## Installation

```bash
composer require enesthedev/translated-routes
```

Publish the config file and create a `routes.php` translation file for every supported locale:

```bash
php artisan vendor:publish --tag="translated-routes-config"
php artisan translated-routes:install
```

The service provider and the `TranslatedRoutes` facade are registered through package auto-discovery.

## Usage

### 1. Write the translations

Each key is the route URI exactly as you register it, parameters included. Each value is the URI to use for that locale.

`lang/en/routes.php`

```php
return [
    'about' => 'about-us',
    'contact' => 'contact',
    'products/{category}/{id}' => 'products/{category}/{id}',
];
```

`lang/tr/routes.php`

```php
return [
    'about' => 'hakkimizda',
    'contact' => 'iletisim',
    'products/{category}/{id}' => 'urunler/{category}/{id}',
];
```

You can also keep all locales in a single `lang/routes.php`:

```php
return [
    'en' => ['about' => 'about-us', 'contact' => 'contact'],
    'tr' => ['about' => 'hakkimizda', 'contact' => 'iletisim'],
];
```

If `lang/routes.php` exists it is used and the per-locale files are ignored. When there is no `lang/` directory in the project root, `resources/lang/` is used.

### 2. Translate the routes

```php
use Illuminate\Support\Facades\Route;

Route::get('about', [PageController::class, 'about'])
    ->name('about')
    ->translate();

Route::get('products/{category}/{id}', [ProductController::class, 'show'])
    ->name('products.show')
    ->translate();

// Every route registered inside the closure is translated
Route::translateGroup(['middleware' => 'auth'], function () {
    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::get('settings/password', [PasswordController::class, 'edit'])->name('password.edit');
});
```

`Route::middleware(...)->translate()` and `Route::group(...)->translate()` are not supported, because Laravel's route registrar does not accept macros. Use `Route::translateGroup()` or call `->translate()` on each route inside a normal group.

With the files above, the routes resolve to:

| Locale | `about` | `products.show` |
|---|---|---|
| `en` | `/about-us` | `/products/electronics/123` |
| `tr` | `/hakkimizda` | `/urunler/electronics/123` |

A route without a matching key keeps its original URI.

### 3. Set the locale before the routes are registered

The URI is translated when the route is registered, using the value of `App::getLocale()` at that moment. Set the locale before your route files load, for example with [mcamara/laravel-localization](https://github.com/mcamara/laravel-localization):

```php
Route::group([
    'prefix' => LaravelLocalization::setLocale(),
    'middleware' => ['localeSessionRedirect'],
], function () {
    Route::get('about', [PageController::class, 'about'])->translate();
});
```

A middleware that calls `App::setLocale()` runs after the routes are registered, so it does not change the translated URIs on its own.

### Wildcards

A `*` in a key matches any part of the URI. Each `*` in the value is replaced with the matching segment:

```php
// lang/tr/routes.php
return [
    'user/*/profile' => 'kullanici/*/profil',
];

Route::get('user/{id}/profile', $action)->translate();
// tr: /kullanici/{id}/profil
```

Exact keys are checked before wildcard keys.

### Facade and helper

```php
use Enes\TranslatedRoutes\Facades\TranslatedRoutes;

TranslatedRoutes::translate('about');          // translation for the current locale
TranslatedRoutes::translate('about', 'tr');    // 'hakkimizda'
TranslatedRoutes::getSupportedLocales();       // the supported_locales config
TranslatedRoutes::getLocaleData();             // current, default and supported locales
TranslatedRoutes::clearCache();                // all locales
TranslatedRoutes::clearCache('en');            // one locale

non_localized_url('/tr/about');                // '/about'
```

## Configuration

`config/translated-routes.php`:

```php
return [
    'supported_locales' => [
        'en' => ['name' => 'English', 'native' => 'English'],
        'tr' => ['name' => 'Turkish', 'native' => 'Türkçe'],
    ],

    'cache_enabled' => true,

    'cache_ttl' => 86400, // seconds
];
```

`supported_locales` drives the install, validate, list, export and clear commands, the Inertia data and `non_localized_url()`. The `name` and `native` labels are what the Inertia middleware shares.

With `cache_enabled`, each locale's translations are stored in Laravel's cache under `translated_routes.{locale}`. Run `php artisan translated-routes:clear` after you edit a translation file.

## Inertia.js

The package registers a `share-inertia-locale` middleware alias. When Inertia is installed, it shares a `locale` prop built by `TranslatedRoutes::getLocaleData()`:

```php
Route::middleware(['web', 'share-inertia-locale'])->group(function () {
    Route::get('about', [PageController::class, 'about'])->translate();
});
```

The prop has this shape (`default` is `app.fallback_locale`):

```typescript
export interface LocaleData {
  code: string;
  name: string;
  native: string;
  active: boolean;
}

export interface PageProps {
  locale: {
    current: string;
    default: string;
    supported: Record<string, LocaleData>;
  };
}
```

A language switcher in React:

```tsx
import { usePage, router } from '@inertiajs/react';
import { PageProps } from '@/types';

export default function LanguageSwitcher() {
  const { locale } = usePage<PageProps>().props;

  return (
    <div className="flex gap-2">
      {Object.values(locale.supported).map((lang) => (
        <button
          key={lang.code}
          onClick={() => router.post('/locale/switch', { locale: lang.code })}
          className={lang.active ? 'font-bold' : ''}
        >
          {lang.native}
        </button>
      ))}
    </div>
  );
}
```

The `/locale/switch` endpoint is yours to write; the package does not provide one.

## Artisan commands

| Command | What it does |
|---|---|
| `translated-routes:install` | Creates `routes.php` for every supported locale, asking before it overwrites a file |
| `translated-routes:validate` | Checks the translation files for missing or inconsistent keys |
| `translated-routes:list [--locale=en]` | Lists the translations for all locales or one |
| `translated-routes:export [--format=json\|js\|ts] [--output=path]` | Exports the translations for a frontend |
| `translated-routes:profile [--iterations=100]` | Benchmarks translation lookups |
| `translated-routes:clear [locale]` | Clears the cache for all locales or one |

`export` writes to `public/translations/routes.{json,js,ts}` unless you pass `--output`. The JS and TypeScript files export the translations and a `getRoute()` function; the TypeScript file also exports `RouteKey` and `Locale` types:

```bash
php artisan translated-routes:export --format=ts --output=resources/js/translations/routes.ts
```

```typescript
import { getRoute } from '@/translations/routes';

getRoute('about', 'tr'); // 'hakkimizda'
```

More examples are in [USAGE_EXAMPLES.md](USAGE_EXAMPLES.md) and [FEATURES.md](FEATURES.md).

## Development

```bash
composer install
composer test            # Pest
composer test-coverage   # Pest with coverage
composer analyse         # PHPStan (Larastan)
composer format          # Laravel Pint
```

GitHub Actions run the tests on PHP 8.3 and 8.4 against Laravel 11 and 12, plus PHPStan and Pint.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

MIT. See [LICENSE.md](LICENSE.md).
