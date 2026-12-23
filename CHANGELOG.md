# Changelog

All notable changes to `translated-routes` will be documented in this file.

## 4.0.3 - 2026-12-23

### Fixed

- `route('about')` threw `Route [about] not defined` when another package called `URL::resolveMissingNamedRoutesUsing()` after this one. Resolvers are now chained whatever the registration order: localized names first, then the other package's resolver, then the one set before this package booted.

## 4.0.2 - 2026-12-12

### Changed

- The funding link on GitHub and Packagist points to the `enesthedev` GitHub account.

## 4.0.1 - 2026-12-12

### Fixed

- `alternates()`, `@hreflang` and the Inertia `locale.alternates` prop added route defaults that are not URI parameters to the URL as a query string, for example `?component=Welcome` on `Route::inertia()` pages. The previous-URI 301 redirect had the same problem. Only the route's URI parameters are used now. Sitemaps were not affected.

## 4.0.0 - 2026-12-12

Localized URLs on top of Laravel's own localization, with no other dependency. See "Upgrading from 3.x" in the README.

### Changed

- `->translate()` and `Route::translateGroup()` register the route once per supported locale: `/about-us` and `/tr/hakkimizda`, named `about.en` and `about.tr`. The default locale has no prefix unless `hide_default_locale` is off.
- Matching a localized route sets the app locale from the URL, before route middleware and controllers run.
- `route('about')` resolves to the current locale's route.
- `->translate()` is expanded after all route files load, so `->name()` and `->middleware()` may follow it.
- Translation keys are the URI without group prefixes.
- Localized copies keep the original route's position, so catch-alls declared later do not swallow them. With the default locale unprefixed, a route starting with a parameter does not match other locales' prefixes, and a translated fallback serves each locale.
- Routes are expanded in one pass and the route collection is rebuilt once: boot time grows linearly with the number of routes.
- PHP 8.3+ and Laravel 12 or 13.

### Added

- Laravel 13 support. CI runs PHP 8.3, 8.4 and 8.5 against Laravel 12 and 13, on pull requests too.
- `localized_route()` and `TranslatedRoutes::alternates()`: a route's URL in any locale.
- `@hreflang` Blade directive with `x-default`.
- `Enes\TranslatedRoutes\Sitemap` and `translated-routes:sitemap`: XML sitemaps with hreflang alternates.
- Previous URIs: `'about' => ['hakkimizda', 'hakkinda']` 301-redirects `/tr/hakkinda` to `/tr/hakkimizda`, keeping parameters and the query string.
- Inertia: `locale` (`current`, `alternates`, lazy) and `locales` (`default`, `supported`), a once prop sent on the first visit only. `alternates` drives language switchers.
- `default_locale` and `hide_default_locale` config.
- `TranslatedRoutes::has()`, `previous()`, `all()`, `locales()`, `defaultLocale()`, `flush()`.
- `translated-routes:validate` reports two keys that translate to the same URI, and skips `/` and fallback routes.
- `route('name')` keeps working with Folio installed: the package chains the missing-route resolver another package set instead of replacing it.
- On Livewire update requests, `alternates()`, `@hreflang` and the Inertia props use the page's route.
- A CI job runs the suite against Laravel's development branch (not required to pass), to catch framework changes early.
- 66 tests that hit real routes over HTTP, cover every command and `route:cache`. PHPStan at level 8.

### Fixed

- Routes in a prefixed group were never translated, because the prefix was part of the lookup key.
- `Route::translateGroup()` missed routes when the group re-registered an existing method and URI, and translated twice when `->translate()` was used inside it.
- A translated route stayed filed under its old URI, so a later route with that URI replaced it.
- Wildcards: `*` matches exactly one segment, other characters in keys are literal, and `$0` or `\1` in a matched segment is no longer a back-reference.
- `non_localized_url()` removed locale codes anywhere in the path. It now removes only a leading segment and keeps the query string.
- `translated-routes:list` listed every route; `validate` reported the same problem twice and never checked unused keys; `export` wrote invalid TypeScript for keys with quotes and hard-coded `en`; `install` scaffolded a key that rewrote a route into one with a new parameter.

### Removed

- PHP 8.2, Laravel 11.
- The cache layer (`cache_enabled`, `cache_ttl`, `clearCache()`, `translated-routes:clear`) and `translated-routes:profile`.
- `FEATURES.md` and `USAGE_EXAMPLES.md`, which described behavior the package did not have.
- The unused `spatie/laravel-package-tools` dependency.

## 3.2.0 - 2025-11-02

### Fixed

- **RouteRegistrar Compatibility**: Removed `RouteRegistrar::macro()` usage (not supported in Laravel)
  - `Route::middleware()->translate()->group()` is no longer supported
  - Use `Route::translateGroup(['middleware' => 'auth'], function() {...})` instead
  - Updated all documentation with correct usage examples
- **Dependency Constraints**: Updated version constraints for Laravel 11/12 compatibility
  - Added support for Pest 3.x/4.x
  - Added support for Collision 8.x/9.x
  - Fixed `prefer-lowest` strategy in CI/CD
- **PHPStan Configuration**: Removed unused `database` path from analysis
  - Cleaned up empty database directories
  - Removed database factories from composer autoload

### Changed

- **Documentation**: Comprehensive update of all `.md` files
  - Updated `README.md` with correct `translateGroup()` usage
  - Updated `USAGE_EXAMPLES.md` with best practices
  - Updated `FEATURES.md` with clarified group translation examples
  - Added clear distinction between two translation methods

### Migration Guide

If you're using:
```php
// ❌ This no longer works
Route::middleware('auth')->translate()->group(function () {...});
```

Change to:
```php
// ✅ Option 1: Use translateGroup (Recommended)
Route::translateGroup(['middleware' => 'auth'], function () {
    Route::get('settings/profile', $action);
});

// ✅ Option 2: Individual translate calls
Route::middleware('auth')->group(function () {
    Route::get('settings/profile', $action)->translate();
});
```

## 3.1.0 - 2025-11-02

### Major Feature Release 🎉

This release implements most of the planned features from the roadmap, significantly enhancing the package's capabilities while maintaining its simple, focused design.

### Added

- **Wildcard Translations**: Support for pattern matching in translation files
  ```php
  'blog/*' => 'blog/*'  // Matches all blog routes
  'user/*/profile' => 'kullanici/*/profil'
  ```
- **Translation Validation Command**: `php artisan translated-routes:validate`
  - Check for missing translations across locales
  - Detect inconsistent keys
  - Identify unused translations
- **Route List Command**: `php artisan translated-routes:list`
  - View all translated routes
  - Filter by locale with `--locale` option
  - Tabular output showing method, URI, name, and locale
- **Translation Export**: `php artisan translated-routes:export`
  - Export to JSON, JavaScript, or TypeScript formats
  - Generate typed interfaces for TypeScript
  - Includes helper functions for frontend usage
  - Perfect for SPAs and PWAs
- **Performance Profiling**: `php artisan translated-routes:profile`
  - Benchmark cold start vs warm cache performance
  - Measure memory usage per locale
  - Get recommendations for optimization
  - Configurable iteration count
- **Explicit Locale Parameter**: `TranslatedRoutes::translate($key, $locale)` now accepts optional locale

### Documentation

- Added "Advanced Features" section to `USAGE_EXAMPLES.md`
- Updated `README.md` with all new commands and features
- Enhanced `FEATURES.md` roadmap with completion status
- Added practical examples for all new features

### Performance

- Wildcard matching optimized with regex caching
- Export command generates production-ready assets
- Profiling tool helps identify bottlenecks

## 3.0.0 - 2025-11-02

### Complete Rewrite - Breaking Changes

This version is a complete architectural redesign focused on simplicity and Laravel-native patterns.

### Philosophy

- **Single Responsibility**: Only translates route URIs
- **Zero Magic**: Simple translation lookup from `lang/{locale}/routes.php`
- **Laravel Native**: Uses `->translate()` macro on routes
- **Locale Agnostic**: Works with any locale management system

### Added

- `->translate()` macro for individual routes
- `->translate()` macro for route groups  
- Automatic parameter preservation
- `non_localized_url()` helper function
- Inertia.js locale data sharing via `share-inertia-locale` middleware
- Cache optimization with static memory cache
- **Two file organization options:**
  - Separate files: `lang/{locale}/routes.php` (recommended)
  - Single file: `lang/routes.php` (simpler for small projects)
- Automatic detection of file structure

### Changed

- **BREAKING**: Package now only handles route translation, not locale management
- **BREAKING**: Uses `App::getLocale()` instead of managing locale internally
- **BREAKING**: Removed all locale detection/switching functionality
- **BREAKING**: Removed redirect middleware
- **BREAKING**: Removed all route helpers except `non_localized_url()`
- **BREAKING**: Routes must explicitly call `->translate()` to be translated
- Simplified configuration (only locales and cache settings)
- Improved caching strategy

### Removed

- `LocalizeRoutes` middleware (use Laravel's locale system)
- `LocaleSessionRedirect` middleware (handle in your app)
- `LocalizationRedirect` middleware (handle in your app)
- All helper functions except `non_localized_url()`
- Route macro methods (use `->translate()` instead)
- Locale detection logic
- Session management
- URL generation helpers

### Upgrade Guide

**Old Way (v2.x)**
```php
Route::group([
    'prefix' => TranslatedRoutes::setLocale(),
    'middleware' => ['localize']
], function () {
    Route::translated('about', $action);
});
```

**New Way (v3.x)**
```php
// Use any locale management you prefer (mcamara/laravel-localization, custom, etc.)
Route::get('about', $action)->translate();

// Or translate entire group
Route::group([], function () {
    Route::get('about', $action);
    Route::get('contact', $action);
})->translate();
```

### Why This Change?

1. **Single Responsibility**: Package now does ONE thing well - route translation
2. **Flexibility**: Works with ANY locale management package/method
3. **Simplicity**: No magic, no hidden behavior
4. **Laravel Native**: Feels like part of Laravel
5. **Performance**: Optimized caching, minimal overhead

### Migration Steps

1. Remove middleware: `localize`, `localeSessionRedirect`, `localizationRedirect`
2. Implement your own locale management (or use mcamara/laravel-localization)
3. Add `->translate()` to routes you want translated
4. Update helper calls: Only `non_localized_url()` is available
5. Clear cache: `php artisan translated-routes:clear`

---

## 2.0.0 - 2025-11-02

### Major Refactoring
- Simplified API
- Route macros added
- Improved documentation

## 1.0.0 - 2025-11-02

### Initial Release
- Multi-language route support
- Laravel 11+ compatibility
