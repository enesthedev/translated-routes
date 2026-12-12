<?php

namespace Enes\TranslatedRoutes;

use Enes\TranslatedRoutes\Http\RedirectToTranslation;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\HtmlString;

class TranslatedRoutes
{
    /** Route action keys written on every localized route. They survive route:cache. */
    public const ACTION_KEY = 'translation_key';

    public const ACTION_LOCALE = 'locale';

    public const ACTION_PREFIX = 'translation_prefix';

    public const ACTION_NAME = 'translation_name';

    public const ACTION_REDIRECT = 'translation_redirect';

    /** @var array<string, array<array-key, mixed>> */
    protected array $loaded = [];

    /** @var array<array-key, mixed>|null */
    protected ?array $singleFile = null;

    /** @var list<Route> */
    protected array $pending = [];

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
        $routes = $this->routes($locale ?? App::getLocale());

        if (isset($routes[$key]) && ($current = self::current($routes[$key])) !== null) {
            return $current;
        }

        foreach ($routes as $pattern => $value) {
            $pattern = (string) $pattern;
            $translation = self::current($value);

            if ($translation === null || ! str_contains($pattern, '*')) {
                continue;
            }

            // Each * matches exactly one path segment.
            $regex = '#^'.str_replace('\*', '([^/]+)', preg_quote($pattern, '#')).'$#';

            if (preg_match($regex, $key, $matches)) {
                array_shift($matches);

                return preg_replace_callback('/\*/', fn () => array_shift($matches) ?? '*', $translation) ?? $translation;
            }
        }

        return null;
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
        if ($this->deferring) {
            $this->pending[] = $route;
        } else {
            $this->expand($route);
        }

        return $route;
    }

    /**
     * Hold localize() calls until expandPending().
     */
    public function defer(): void
    {
        $this->deferring = true;
    }

    public function expandPending(): void
    {
        $this->deferring = false;
        $pending = $this->pending;
        $this->pending = [];

        $live = [];
        foreach ($this->router()->getRoutes()->getRoutes() as $route) {
            $live[spl_object_id($route)] = true;
        }

        foreach ($pending as $route) {
            // A route replaced by a later one with the same method and URI is gone: skip it.
            if (isset($live[spl_object_id($route)])) {
                $this->expand($route);
            }
        }
    }

    protected function expand(Route $route): void
    {
        $locales = $this->locales();

        if ($locales === [] || $route->getAction(self::ACTION_LOCALE) !== null) {
            return;
        }

        $prefix = trim((string) $route->getPrefix(), '/');
        $key = $this->stripPrefix($route->uri(), $prefix);
        $name = $route->getName();

        foreach ($locales as $i => $locale) {
            $localized = $i === 0 ? $route : clone $route;

            $action = array_merge($localized->getAction(), [
                self::ACTION_KEY => $key,
                self::ACTION_LOCALE => $locale,
                self::ACTION_PREFIX => $prefix,
                self::ACTION_NAME => $name,
            ]);

            if ($name !== null) {
                $action['as'] = "{$name}.{$locale}";
            }

            $localized->setAction($action);
            $localized->setUri($this->uriFor($key, $prefix, $locale));

            $i === 0 ? $this->refile($localized) : $this->router()->getRoutes()->add($localized);

            if (in_array('GET', $localized->methods(), true)) {
                foreach ($this->previous($key, $locale) as $old) {
                    $this->addRedirect($this->join($this->localePrefix($locale), $prefix, $old), $localized->uri());
                }
            }
        }
    }

    protected function addRedirect(string $from, string $to): void
    {
        $action = RedirectToTranslation::class.'@__invoke';

        $route = new Route(['GET', 'HEAD'], $from, [
            'uses' => $action,
            'controller' => $action,
            self::ACTION_REDIRECT => $to,
        ]);

        $route->setRouter($this->router())->setContainer(app());
        $this->router()->getRoutes()->add($route);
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
        $route ??= $this->router()->current();
        $key = $route?->getAction(self::ACTION_KEY);

        if ($route === null || $key === null) {
            return [];
        }

        $parameters ??= $route->hasParameters() ? $route->parameters() : [];
        $prefix = (string) $route->getAction(self::ACTION_PREFIX);
        $urls = [];

        foreach ($this->locales() as $locale) {
            $localized = (clone $route)->setUri($this->uriFor($key, $prefix, $locale));
            $urls[$locale] = URL::toRoute($localized, $parameters, $absolute);
        }

        return $urls;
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

        if (isset($alternates[$this->defaultLocale()])) {
            $tags[] = $this->link('x-default', $alternates[$this->defaultLocale()]);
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

    protected function router(): Router
    {
        return app('router');
    }

    /**
     * setUri() does not move the route inside the RouteCollection: it stays filed under the
     * old URI and name, so a later route with that URI would silently replace it. Re-file it.
     */
    protected function refile(Route $route): void
    {
        $routes = $this->router()->getRoutes();

        if (! $routes instanceof RouteCollection) {
            return;
        }

        // ponytail: reaches into RouteCollection's protected arrays by identity, not by name,
        // so it survives the Laravel 12 -> 13 layout change; O(routes) per translated route.
        (function () use ($route) {
            foreach (get_object_vars($this) as $property => $entries) {
                if (! is_array($entries)) {
                    continue;
                }

                foreach ($entries as $key => $entry) {
                    if ($entry === $route) {
                        unset($this->{$property}[$key]);
                    } elseif (is_array($entry)) {
                        foreach ($entry as $innerKey => $inner) {
                            if ($inner === $route) {
                                unset($this->{$property}[$key][$innerKey]);
                            }
                        }
                    }
                }
            }

            $this->add($route);
        })->call($routes);
    }
}
