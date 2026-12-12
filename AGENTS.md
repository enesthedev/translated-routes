# AGENTS.md

Laravel package `enesthedev/translated-routes` (namespace `Enes\TranslatedRoutes`). Laravel 12/13, PHP 8.3+. User docs: README.md. Usage reference for apps: `resources/boost/skills/translated-routes-development/SKILL.md`.

## Commands

```bash
composer test      # Pest on Orchestra Testbench
composer analyse   # PHPStan level 8 (src, config), no baseline
composer format    # Pint; run before finishing
```

## Layout

- `src/TranslatedRoutes.php`: the singleton. Lang file loading, `translate()` with `*` wildcards, route expansion (`localize`/`group` mark routes, `expandPending` expands them and rebuilds the collection once), URL helpers, hreflang, locale data.
- `src/TranslatedRoutesServiceProvider.php`: config merge, commands, deferred expansion until boot ends, `Route::translate()` / `Router::translateGroup()` macros, `RouteMatched` locale listener, `resolveMissingNamedRoutesUsing` fallback, `@hreflang`, `share-inertia-locale` alias.
- `src/Http/RedirectToTranslation.php`: 301 from a previous URI. `src/Sitemap.php`, `src/Middleware/ShareInertiaData.php`, `src/Commands/*`, `src/helpers.php`, `src/Facades/TranslatedRoutes.php` (keep its `@method` docblock in sync with public methods).
- `resources/boost/`: Laravel Boost guideline and skill shipped to apps. Update them when public behavior changes, together with README.md and llms.txt.
- `tests/`: Pest. `tests/fixtures/lang/{en,tr}/routes.php` and `tests/fixtures/single/routes.php` are the translation fixtures.

## Invariants

- A route is localized once. `expand()` skips any route that already has the `locale` action key; keep that guard.
- Everything a localized route needs at request time lives in its action array (`TranslatedRoutes::ACTION_*` keys, string values only), so it survives `route:cache`. No closures, objects or per-process state on routes. The redirect route uses a controller string, not a closure.
- The first locale reuses the original Route object. `setUri()` does not move it inside `RouteCollection`, so `expandPending()` rebuilds the collection (translated routes last) and calls `Router::setRoutes()`.
- The default locale is read once at boot; `config('app.locale')` changes per request after `App::setLocale()`.
- Translation keys are URIs without group prefixes; prefixes are kept, never translated.
- No new runtime dependencies. `require` stays `php` + `illuminate/*`. Inertia stays optional (`class_exists` guard).
- Public API (macros, helpers, facade methods, config keys, command names, route names `{name}.{locale}`) is semver; breaking changes go in CHANGELOG.md and the README upgrade section.

## Tests

- Behavior tests go through HTTP: register routes in the test, then `$this->get('/tr/...')` and assert status, body, redirects. Do not test by inspecting internals alone.
- Routes added inside a test register after boot, so they expand immediately: call `->name()` before `->translate()`, or wrap with `TranslatedRoutes::defer()` / `expandPending()` to test boot-time ordering.
- Cover the `route:cache` path (`CompiledRouteCollection`) when touching action keys or route registration.
- Every bug fix gets a failing test first.

## Style

Pint defaults. Typed signatures, PHPStan-clean without ignores. Small methods, no new abstractions for a single use. Comments explain why, not what.
