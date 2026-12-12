<?php

namespace Enes\TranslatedRoutes\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static string translate(string $key, ?string $locale = null)
 * @method static bool has(string $key, ?string $locale = null)
 * @method static list<string> previous(string $key, ?string $locale = null)
 * @method static \Illuminate\Routing\Route localize(\Illuminate\Routing\Route $route)
 * @method static void group(array<string, mixed> $attributes, \Closure|array<array-key, mixed>|string $routes)
 * @method static string localizedRoute(string $name, mixed $parameters = [], ?string $locale = null, bool $absolute = true)
 * @method static array<string, string> alternates(?\Illuminate\Routing\Route $route = null, ?array<string, mixed> $parameters = null, bool $absolute = true)
 * @method static \Illuminate\Support\HtmlString hreflang()
 * @method static array<string, mixed> uriParameters(\Illuminate\Routing\Route $route)
 * @method static list<string> locales()
 * @method static string defaultLocale()
 * @method static array<string, array<array-key, mixed>> all()
 * @method static array<string, array{name?: string, native?: string}> getSupportedLocales()
 * @method static array{current: string, default: string, supported: array<string, array{code: string, name: string, native: string, active: bool}>, alternates: array<string, string>} getLocaleData()
 * @method static string getNonLocalizedUrl(string $url)
 * @method static void flush()
 *
 * @see \Enes\TranslatedRoutes\TranslatedRoutes
 */
class TranslatedRoutes extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Enes\TranslatedRoutes\TranslatedRoutes::class;
    }
}
