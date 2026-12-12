<?php

namespace Enes\TranslatedRoutes;

use Closure;
use Enes\TranslatedRoutes\Http\RedirectToTranslation;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\Router;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class TranslatedRoutes
{
    /** Route action keys written on every localized route. They survive route:cache. */
    public const ACTION_KEY = 'translation_key';

    public const ACTION_LOCALE = 'locale';

    public const ACTION_PREFIX = 'translation_prefix';

    public const ACTION_REDIRECT = 'translation_redirect';

    /** Set by ->translate() and translateGroup() until the route is expanded. */
    protected const ACTION_PENDING = 'translation_pending';

    /** @var array<string, array<array-key, mixed>> */
    protected array $loaded = [];

    /** @var array<array-key, mixed>|null */
    protected ?array $singleFile = null;

    protected bool $pending = false;

    /** @var array<string, array<string, string|null>> find() results per locale and key. */
    protected array $found = [];

    /** @var array<string, list<array{string, string}>> [regex, translation] of the * keys, per locale. */
    protected array $wildcards = [];

    protected bool $deferring = false;

    protected ?string $defaultLocale = null;

    /*
    |--------------------------------------------------------------------------
    | Translations
    |--------------------------------------------------------------------------
    */

    /**
     * Translate a route key (the URI as written in the route definition) for a locale.
     * Returns the key unchanged when no translation exists.
     */
    public function translate(string $key, ?string $locale = null): string
    {
        return $this->find($key, $locale) ?? $key;
    }

    /**
     * Whether a translation (exact or wildcard) exists for the key.
     */
    public function has(string $key, ?string $locale = null): bool
    {
        return $this->find($key, $locale) !== null;
    }

    /**
     * Previous URIs of a key, from a value written as ['current', 'old', 'older'].
     *
     * @return list<string>
     */
    public function previous(string $key, ?string $locale = null): array
    {
        $value = $this->routes($locale ?? App::getLocale())[$key] ?? null;

        return is_array($value) ? array_values(array_filter(array_slice($value, 1), 'is_string')) : [];
    }

    /**
     * The current URI of a lang file value: the string itself, or the first item of a list.
     */
    public static function current(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = reset($value);
        }

        return is_string($value) ? $value : null;
    }

    /**
     * All route translations of the supported locales, keyed by locale, as written in the lang files.
     *
     * @return array<string, array<array-key, mixed>>
     */
    public function all(): array
    {
        $all = [];

        foreach ($this->locales() as $locale) {
            $all[$locale] = $this->routes($locale);
        }

        return $all;
    }

    protected function find(string $key, ?string $locale): ?string
    {
        $locale ??= App::getLocale();

        if (isset($this->found[$locale]) && array_key_exists($key, $this->found[$locale])) {
            return $this->found[$locale][$key];
        }

        $routes = $this->routes($locale);

        if (isset($routes[$key]) && ($current = self::current($routes[$key])) !== null) {
            return $this->found[$locale][$key] = $current;
        }

        foreach ($this->wildcards[$locale] ??= $this->compileWildcards($routes) as [$regex, $translation]) {
            if (preg_match($regex, $key, $matches)) {
                array_shift($matches);

                return $this->found[$locale][$key] = preg_replace_callback('/\*/', fn () => array_shift($matches) ?? '*', $translation) ?? $translation;
            }
        }

        return $this->found[$locale][$key] = null;
    }

    /**
     * @param  array<array-key, mixed>  $routes
     * @return list<array{string, string}>
     */
    protected function compileWildcards(array $routes): array
    {
        $wildcards = [];

        foreach ($routes as $pattern => $value) {
            $translation = self::current($value);

            if ($translation !== null && str_contains((string) $pattern, '*')) {
                // Each * matches exactly one path segment.
                $wildcards[] = ['#^'.str_replace('\*', '([^/]+)', preg_quote((string) $pattern, '#')).'$#', $translation];
            }
        }

        return $wildcards;
    }

    /*
    |--------------------------------------------------------------------------
    | Route registration
    |--------------------------------------------------------------------------
    */

    /**
     * Register a copy of the route for every supported locale. While the app is still
     * booting (route files loading) this waits until boot ends, so ->name(), ->middleware()
     * and the like may come after ->translate().
     */
    public function localize(Route $route): Route
    {
        $route->setAction([...$route->getAction(), self::ACTION_PENDING => '1']);
        $this->pending = true;
        $this->expandUnlessDeferring();

        return $route;
    }

    /**
     * Route::group() whose routes are all localized.
     *
     * @param  array<string, mixed>  $attributes
     * @param  Closure|array<array-key, mixed>|string  $routes
     */
    public function group(array $attributes, Closure|array|string $routes): void
    {
        // Unknown group attributes end up in every route's action, nested groups included.
        $this->router()->group([...$attributes, self::ACTION_PENDING => '1'], $routes);
        $this->pending = true;
        $this->expandUnlessDeferring();
    }

    /**
     * Hold localize() calls until expandPending().
     */
    public function defer(): void
    {
        $this->deferring = true;
    }

    /**
     * Expand every route marked for translation, then rebuild the route collection once:
     * setUri() does not move a route inside RouteCollection, and rebuilding is O(routes).
     */
    public function expandPending(): void
    {
        $this->deferring = false;

        if (! $this->pending) {
            return;
        }

        $this->pending = false;
        $all = [];
        $expanded = false;

        // A route replaced by a later one with the same method and URI is no longer listed here.
        foreach ($this->router()->getRoutes()->getRoutes() as $route) {
            $action = $route->getAction();

            if (! isset($action[self::ACTION_PENDING])) {
                $all[] = $route;

                continue;
            }

            unset($action[self::ACTION_PENDING]);
            $route->setAction($action);
            $routes = $this->expand($route);
            $expanded = $expanded || $routes !== [];
            // The copies take the original's place, so declaration order (catch-alls last) still holds.
            array_push($all, ...($routes ?: [$route]));
        }

        if (! $expanded) {
            return;
        }

        $collection = new RouteCollection;
        foreach ($all as $route) {
            $collection->add($route);
        }

        $this->router()->setRoutes($collection);
    }

    /**
     * An unprefixed route starting with a parameter ("{category}/{slug}", fallbacks) would
     * also match "/tr/...": keep that parameter from matching a locale prefix.
     *
     * @param  list<string>  $locales
     */
    protected function keepOutOfLocalePrefixes(Route $route, string $locale, array $locales): void
    {
        if ($this->localePrefix($locale) !== '' || ! preg_match('#^\{(\w+)\??\}#', $route->uri(), $match)) {
            return;
        }

        $others = array_map(fn ($l) => preg_quote($l, '#'), array_diff($locales, [$locale]));

        if ($others !== []) {
            $route->where($match[1], '(?!(?:'.implode('|', $others).')(?:/|$))(?:'.($route->wheres[$match[1]] ?? '[^/]+').')');
        }
    }

    protected function expandUnlessDeferring(): void
    {
        if (! $this->deferring) {
            $this->expandPending();
        }
    }

    /**
     * The route in its first locale, plus a copy per other locale and the redirects
     * from previous URIs. Empty when there is nothing to do.
     *
     * @return list<Route>
     */
    protected function expand(Route $route): array
    {
        $locales = $this->locales();

        if ($locales === [] || $route->getAction(self::ACTION_LOCALE) !== null) {
            return [];
        }

        $prefix = trim((string) $route->getPrefix(), '/');
        $key = $this->stripPrefix($route->uri(), $prefix);
        $name = $route->getName();
        $routes = [];

        foreach ($locales as $i => $locale) {
            $localized = $i === 0 ? $route : clone $route;

            $action = array_merge($localized->getAction(), [
                self::ACTION_KEY => $key,
                self::ACTION_LOCALE => $locale,
                self::ACTION_PREFIX => $prefix,
            ]);

            if ($name !== null) {
                $action['as'] = "{$name}.{$locale}";
            }

            $localized->setAction($action);
            $localized->setUri($this->uriFor($key, $prefix, $locale));
            $this->keepOutOfLocalePrefixes($localized, $locale, $locales);
            $routes[] = $localized;

            if (in_array('GET', $localized->methods(), true)) {
                foreach ($this->previous($key, $locale) as $old) {
                    $routes[] = $this->router()->newRoute(['GET', 'HEAD'], $this->join($this->localePrefix($locale), $prefix, $old), [
                        'uses' => RedirectToTranslation::class.'@__invoke',
                        'controller' => RedirectToTranslation::class.'@__invoke',
                        self::ACTION_REDIRECT => $localized->uri(),
                    ]);
                }
            }
        }

        return $routes;
    }

    /*
    |--------------------------------------------------------------------------
    | URLs
    |--------------------------------------------------------------------------
    */

    /**
     * URL of a named route in a locale (default: the current one).
     *
     * @param  mixed  $parameters
     */
    public function localizedRoute(string $name, $parameters = [], ?string $locale = null, bool $absolute = true): string
    {
        $locale ??= App::getLocale();

        return URL::route($this->router()->has("{$name}.{$locale}") ? "{$name}.{$locale}" : $name, $parameters, $absolute);
    }

    /**
     * URLs of a translated route (default: the current one) in every supported locale.
     * Empty when the route is not translated.
     *
     * @param  array<string, mixed>|null  $parameters  Defaults to the route's current parameters.
     * @return array<string, string>
     */
    public function alternates(?Route $route = null, ?array $parameters = null, bool $absolute = true): array
    {
        $route ??= $this->currentPageRoute();
        $key = $route?->getAction(self::ACTION_KEY);

        if ($route === null || $key === null) {
            return [];
        }

        $parameters ??= self::uriParameters($route);
        $prefix = (string) $route->getAction(self::ACTION_PREFIX);
        $urls = [];

        foreach ($this->locales() as $locale) {
            $localized = (clone $route)->setUri($this->uriFor($key, $prefix, $locale));
            $urls[$locale] = URL::toRoute($localized, $parameters, $absolute);
        }

        return $urls;
    }

    /**
     * The route's URI parameters. parameters() also holds defaults that are not in the URI
     * (Route::inertia()'s component, Route::view()'s view), which would become a query string.
     *
     * @return array<string, mixed>
     */
    public static function uriParameters(Route $route): array
    {
        return $route->hasParameters() ? Arr::only($route->parameters(), $route->parameterNames()) : [];
    }

    /**
     * <link rel="alternate" hreflang="..."> tags for the current page, plus x-default.
     */
    public function hreflang(): HtmlString
    {
        $alternates = $this->alternates();
        $tags = [];

        foreach ($alternates as $locale => $url) {
            $tags[] = $this->link($locale, $url);
        }

        if ($default = $alternates[$this->defaultLocale()] ?? null) {
            $tags[] = $this->link('x-default', $default);
        }

        return new HtmlString(implode("\n", $tags));
    }

    /**
     * Remove a leading locale segment from a path or URL: "/tr/about?x=1" becomes "/about?x=1".
     */
    public function getNonLocalizedUrl(string $url): string
    {
        $locales = array_map(fn ($l) => preg_quote($l, '#'), $this->locales());

        if ($locales === []) {
            return $url;
        }

        $result = preg_replace(
            '#^((?:[a-z][a-z0-9+.-]*://[^/?\#]+)?/?)(?:'.implode('|', $locales).')(?=[/?\#]|$)/?#i',
            '$1',
            $url
        ) ?? $url;

        return $result === '' ? '/' : $result;
    }

    /*
    |--------------------------------------------------------------------------
    | Locales
    |--------------------------------------------------------------------------
    */

    /**
     * @return array<string, array{name?: string, native?: string}>
     */
    public function getSupportedLocales(): array
    {
        return Config::get('translated-routes.supported_locales', []);
    }

    /**
     * @return list<string>
     */
    public function locales(): array
    {
        return array_map('strval', array_keys($this->getSupportedLocales()));
    }

    /**
     * The locale without a URL prefix (when hide_default_locale is on) and the x-default of hreflang.
     */
    public function defaultLocale(): string
    {
        return $this->defaultLocale ??= Config::get('translated-routes.default_locale') ?? Config::get('app.locale', 'en');
    }

    /**
     * @return array{current: string, default: string, supported: array<string, array{code: string, name: string, native: string, active: bool}>, alternates: array<string, string>}
     */
    public function getLocaleData(): array
    {
        $currentLocale = App::getLocale();
        $locales = [];

        foreach ($this->getSupportedLocales() as $code => $properties) {
            $locales[$code] = [
                'code' => $code,
                'name' => $properties['name'] ?? $code,
                'native' => $properties['native'] ?? $code,
                'active' => $code === $currentLocale,
            ];
        }

        return [
            'current' => $currentLocale,
            'default' => $this->defaultLocale(),
            'supported' => $locales,
            'alternates' => $this->alternates(),
        ];
    }

    /**
     * Forget loaded translation files (they are read once per process).
     */
    public function flush(): void
    {
        $this->loaded = [];
        $this->singleFile = null;
        $this->found = [];
        $this->wildcards = [];
    }

    /*
    |--------------------------------------------------------------------------
    | Internals
    |--------------------------------------------------------------------------
    */

    /**
     * @return array<array-key, mixed>
     */
    protected function routes(string $locale): array
    {
        if (isset($this->loaded[$locale])) {
            return $this->loaded[$locale];
        }

        // Option 1: one file for all locales (lang/routes.php)
        if ($this->singleFile === null) {
            $path = App::langPath('routes.php');
            $this->singleFile = is_file($path) ? (array) require $path : [];
        }

        if ($this->singleFile !== []) {
            return $this->loaded[$locale] = (array) ($this->singleFile[$locale] ?? []);
        }

        // Option 2: one file per locale (lang/{locale}/routes.php)
        $path = App::langPath("{$locale}/routes.php");

        return $this->loaded[$locale] = is_file($path) ? (array) require $path : [];
    }

    protected function uriFor(string $key, string $prefix, string $locale): string
    {
        return $this->join($this->localePrefix($locale), $prefix, $this->translate($key, $locale));
    }

    protected function localePrefix(string $locale): string
    {
        return Config::get('translated-routes.hide_default_locale', true) && $locale === $this->defaultLocale() ? '' : $locale;
    }

    protected function stripPrefix(string $uri, string $prefix): string
    {
        if ($prefix === '' || ! str_starts_with($uri.'/', $prefix.'/')) {
            return $uri;
        }

        return ltrim(substr($uri, strlen($prefix)), '/') ?: '/';
    }

    protected function join(string ...$parts): string
    {
        return implode('/', array_filter(array_map(fn ($p) => trim($p, '/'), $parts), fn ($p) => $p !== '')) ?: '/';
    }

    protected function link(string $hreflang, string $url): string
    {
        return '<link rel="alternate" hreflang="'.e($hreflang).'" href="'.e($url).'">';
    }

    /**
     * The route of the page being viewed. A Livewire update request runs on Livewire's own
     * route; the page it came from is in the component snapshot.
     */
    protected function currentPageRoute(): ?Route
    {
        if (! class_exists(Livewire::class) || ! Livewire::isLivewireRequest()) {
            return $this->router()->current();
        }

        try {
            return $this->router()->getRoutes()->match(Request::create(Livewire::originalUrl(), Livewire::originalMethod()));
        } catch (HttpExceptionInterface) {
            return null;
        }
    }

    protected function router(): Router
    {
        return app('router');
    }
}
